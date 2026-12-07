<?php

namespace App\Modules\Operacao\Pinhabel\Legado\Acoes;

use App\Core\Audit\AuditLogger;
use App\Modules\Operacao\Pinhabel\Legado\AcaoRecusada;
use App\Modules\Operacao\Pinhabel\Legado\GoogleAgenda;
use App\Modules\Operacao\Pinhabel\Models\AgendaCirurgica;
use App\Modules\Operacao\Pinhabel\Models\Entrada;
use App\Modules\Operacao\Pinhabel\Models\FechamentoCirurgia;
use Illuminate\Support\Collection;

/**
 * Cirurgias da Pinhabel (PB04), como o lib/agendamentos.mjs da ponte dela: agendar (código CG)
 * e fechar (código C) com a reserva no caixa e as parcelas do cartão. Cada ação roda numa
 * transação só (Despachante). PB09: editar e cancelar pelo Painel Central, levando a mudança para
 * o agendamento ligado. PB11: o evento do Google Agenda acompanha (criar, mover, excluir), enviado
 * pelo Despachante logo depois de gravar.
 */
final readonly class Cirurgias
{
    use Dados, Registros;

    public function __construct(private AuditLogger $audit, private GoogleAgenda $google) {}

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function agendarCirurgia(array $dados): array
    {
        $this->exigir($dados, ['paciente', 'data', 'hospital', 'procedimento']);
        $data = $this->data($dados['data']);

        $agenda = AgendaCirurgica::query()->create([
            'codigo' => $this->proximoCodigo(AgendaCirurgica::class, 'CG'),
            'data' => $data,
            'horario' => $this->texto($dados, 'horario', 20),
            'paciente' => self::nomeLegado($this->texto($dados, 'paciente') ?? ''),
            'telefone' => $this->texto($dados, 'telefone', 40),
            'convenio' => $this->texto($dados, 'convenio', 120) ?? 'PARTICULAR',
            'hospital' => $this->texto($dados, 'hospital'),
            'procedimento' => $this->texto($dados, 'procedimento'),
            'medico' => $this->texto($dados, 'medico'),
            'descricao' => $this->texto($dados, 'descricao', 5000),
            'observacoes' => $this->texto($dados, 'observacoes', 5000),
        ]);

        $resultado = ['ok' => true, 'id_agendamento' => $agenda->codigo];

        // Convite do Google Agenda: só quando a tela manda e-mails, como no legado.
        $emails = is_array($dados['emails_calendario'] ?? null) ? $dados['emails_calendario'] : [];
        $emails = array_values(array_filter(
            array_map(fn (mixed $e): string => is_string($e) ? mb_strtolower(trim($e)) : '', $emails),
            fn (string $e): bool => str_contains($e, '@'),
        ));
        if ($emails !== []) {
            $resultado['calendar'] = $this->google->criar($agenda, $emails);
        }

        // A data vai para o fechamento ativo mais recente da paciente (Painel Central).
        $codigoPaciente = $this->pacienteDoNome($this->texto($dados, 'paciente') ?? '')?->codigo;
        if ($codigoPaciente !== null) {
            $fechamento = FechamentoCirurgia::query()->where('id_paciente', $codigoPaciente)->where('status', '!=', 'Cancelada')
                ->orderByDesc('data_fechamento')->orderByDesc('id')->first();
            if ($fechamento !== null) {
                $fechamento->update(['data_cirurgia' => $data]);
                $resultado['fechamento_sincronizado'] = true;
            }
        }

        $this->audit->record('operacao_pinhabel.cirurgia.agendada', $agenda, after: [
            'codigo' => $agenda->codigo, 'data' => $data, 'hospital' => $agenda->hospital, 'procedimento' => $agenda->procedimento,
        ]);

        return $resultado;
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function fecharCirurgia(array $dados): array
    {
        $this->exigir($dados, ['paciente', 'consultora', 'data_fechamento', 'valor']);

        $valorReserva = $this->numeroBR($dados['valor_reserva'] ?? null);
        $pagamentos = $valorReserva > 0 ? $this->pagamentos($dados, $valorReserva) : [];
        if ($valorReserva > 0 && $pagamentos === []) {
            throw new AcaoRecusada('forma de pagamento da reserva é obrigatória quando valor_reserva > 0');
        }

        $codigoPaciente = $this->pacienteDoNome($this->texto($dados, 'paciente') ?? '')?->codigo;
        $paciente = self::nomeLegado($this->texto($dados, 'paciente') ?? '');
        $dataFechamento = $this->data($dados['data_fechamento']);

        $fechamento = FechamentoCirurgia::query()->create([
            'codigo' => $this->proximoCodigo(FechamentoCirurgia::class, 'C'),
            'id_paciente' => $codigoPaciente,
            'paciente' => $paciente,
            'consultora' => $this->texto($dados, 'consultora'),
            'data_fechamento' => $dataFechamento,
            'data_cirurgia' => $this->dataOuTexto($dados['data_cirurgia'] ?? null),
            'valor' => $this->numeroBR($dados['valor']),
            'valor_reserva' => $valorReserva,
            'status' => $this->texto($dados, 'status', 30) ?? 'Fechada',
        ] + $this->nf($dados));

        $resultado = ['ok' => true, 'id_cirurgia' => $fechamento->codigo, 'id_paciente' => $codigoPaciente ?? ''];

        // Reserva paga: uma entrada por forma de pagamento e, no crédito parcelado, as parcelas futuras.
        if ($valorReserva > 0) {
            $parcelas = 0;
            foreach ($pagamentos as $p) {
                $entrada = $this->lancarEntrada([
                    'id_paciente' => $codigoPaciente,
                    'id_referencia' => $fechamento->codigo,
                    'data' => (string) $dataFechamento,
                    'paciente' => $paciente,
                    'origem' => $this->texto($dados, 'origem'),
                    'forma' => $p['forma'],
                    'parcelas' => $p['parcelas'],
                    'valor' => $p['valor'],
                    'tipo' => 'Cirurgia',
                    'tipo_lancamento' => 'Reserva cirurgia',
                ]);
                $parcelas += $this->gerarParcelasCartao($entrada);
            }
            $resultado['reserva_entradas_gravadas'] = count($pagamentos);
            $resultado['reserva_parcelas_geradas'] = $parcelas;
        }

        $this->audit->record('operacao_pinhabel.cirurgia.fechada', $fechamento, after: [
            'codigo' => $fechamento->codigo, 'valor' => $fechamento->valor, 'valor_reserva' => $valorReserva, 'status' => $fechamento->status,
        ]);

        return $resultado;
    }

    /**
     * Quem só agenda vê se a cirurgia já foi fechada, e por qual consultora (o fechamento mais recente).
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function buscarCirurgiaDoPaciente(array $dados): array
    {
        $fechadas = $this->fechamentosAtivos($this->texto($dados, 'paciente'))
            ->sortByDesc(fn (FechamentoCirurgia $f): string => (string) $f->data_fechamento?->toDateString())->values();
        $ultima = $fechadas->first();
        if ($ultima === null) {
            return ['ok' => true, 'encontrada' => false];
        }

        return [
            'ok' => true,
            'encontrada' => true,
            'consultora' => (string) $ultima->consultora,
            'id_cirurgia' => $ultima->codigo,
            'data_cirurgia' => (string) $ultima->data_cirurgia,
            'valor' => (float) $ultima->valor,
            'total' => $fechadas->count(),
        ];
    }

    /**
     * Fechamentos ativos da paciente, para o aviso de fechamento repetido na mesma data.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function buscarCirurgiasPaciente(array $dados): array
    {
        $itens = $this->fechamentosAtivos($this->texto($dados, 'paciente'))->map(fn (FechamentoCirurgia $f): array => [
            'id_cirurgia' => $f->codigo,
            'data_fechamento' => $f->data_fechamento?->toDateString() ?? '',
            'data_cirurgia' => (string) $f->data_cirurgia,
            'consultora' => (string) $f->consultora,
            'valor' => (float) $f->valor,
        ])->values()->all();

        return ['ok' => true, 'itens' => $itens];
    }

    /**
     * Painel Central: muda só o que veio no fechamento e, se mudou algo do agendamento
     * (data, horário, hospital, procedimento, médico, telefone, descrição, observações, convênio),
     * leva para o agendamento ligado (pelo código CG ou, sem ele, o próximo da paciente).
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function atualizarCirurgia(array $dados): array
    {
        $this->exigir($dados, ['id_cirurgia']);
        $codigo = (string) $this->texto($dados, 'id_cirurgia', 20);
        $fechamento = $this->fechamento($codigo);
        $pacienteFech = $fechamento->paciente;

        $patch = [];
        if ($this->texto($dados, 'data_fechamento', 20) !== null) {
            $patch['data_fechamento'] = $this->data($dados['data_fechamento']);
        }
        if ($this->texto($dados, 'data_cirurgia', 60) !== null) {
            $patch['data_cirurgia'] = $this->data($dados['data_cirurgia']);
        }
        if ($this->texto($dados, 'paciente') !== null) {
            $patch['paciente'] = $this->texto($dados, 'paciente');
        }
        if (array_key_exists('consultora', $dados)) {
            $patch['consultora'] = $this->texto($dados, 'consultora');
        }
        foreach (['valor', 'valor_reserva'] as $campo) {
            if (isset($dados[$campo]) && $dados[$campo] !== '') {
                $patch[$campo] = $this->numeroBR($dados[$campo]);
            }
        }
        if ($this->texto($dados, 'status', 30) !== null) {
            $patch['status'] = $this->texto($dados, 'status', 30);
        }
        $atualizou = array_keys($patch);
        if (self::temNf($dados)) {
            $patch += $this->nf($dados);
            $atualizou = [...$atualizou, 'nota_fiscal', 'status_nf', 'data_envio_nf', 'valor_nf'];
        }

        $antes = array_intersect_key($fechamento->only(array_keys($patch)), $patch);
        if ($patch !== []) {
            $fechamento->update($patch);
        }

        $sincronizar = $this->texto($dados, 'data_cirurgia', 60) !== null || $this->texto($dados, 'horario', 20) !== null
            || $this->texto($dados, 'hospital') !== null || $this->texto($dados, 'procedimento') !== null
            || array_intersect(['medico', 'telefone', 'descricao', 'observacoes', 'convenio'], array_keys($dados)) !== [];
        $agenda = ['atualizada' => false];
        $calendar = ['ok' => false, 'motivo' => 'sem sincronização'];
        if ($sincronizar) {
            $ag = $this->agendamentoParaSync($this->texto($dados, 'id_agendamento', 20), $pacienteFech);
            if ($ag !== null) {
                $agPatch = [];
                if (isset($patch['data_cirurgia'])) {
                    $agPatch['data'] = $patch['data_cirurgia'];
                }
                if (isset($dados['horario'])) {
                    $agPatch['horario'] = $this->texto($dados, 'horario', 20);
                }
                foreach (['hospital', 'procedimento'] as $campo) {
                    if ($this->texto($dados, $campo) !== null) {
                        $agPatch[$campo] = $this->texto($dados, $campo);
                    }
                }
                foreach (['medico' => 255, 'telefone' => 40, 'descricao' => 5000, 'observacoes' => 5000] as $campo => $max) {
                    if (array_key_exists($campo, $dados) && $dados[$campo] !== null) {
                        $agPatch[$campo] = $this->texto($dados, $campo, $max);
                    }
                }
                if (array_key_exists('convenio', $dados)) {
                    $agPatch['convenio'] = $this->texto($dados, 'convenio', 120) ?? '';
                }
                if ($agPatch !== []) {
                    $ag->update($agPatch);
                }
                $agenda = ['atualizada' => true] + array_fill_keys(array_keys($agPatch), true) + ['id_agendamento' => $ag->codigo];
                $calendar = $this->google->mover($ag);
                $atualizou[] = 'agenda+calendar';
            } else {
                $agenda['aviso'] = 'Sem agendamento futuro pra esse paciente — só o Fechamento foi atualizado.';
            }
        }

        $this->audit->record('operacao_pinhabel.cirurgia.atualizada', $fechamento, before: $antes, after: $patch + ['agenda' => $agenda['id_agendamento'] ?? null]);

        return ['ok' => true, 'id_cirurgia' => $codigo, 'atualizou' => $atualizou, 'agenda' => $agenda, 'calendar' => $calendar];
    }

    /**
     * Painel Central: com pagamento lançado, só cancela depois da confirmação (o pagamento fica
     * na cirurgia cancelada). O agendamento ligado também fica Cancelado.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function cancelarCirurgia(array $dados): array
    {
        $this->exigir($dados, ['id_cirurgia']);
        $codigo = (string) $this->texto($dados, 'id_cirurgia', 20);
        $fechamento = $this->fechamento($codigo);

        if (($dados['confirmar_pagamento'] ?? null) !== true) {
            $pago = round((float) Entrada::query()->where('id_referencia', $codigo)->get()
                ->filter(fn (Entrada $e): bool => self::norm($e->status) !== 'cancelada')
                ->sum(fn (Entrada $e): float => (float) $e->valor), 2);
            if ($pago > 0) {
                return [
                    'ok' => false,
                    'precisa_confirmar' => true,
                    'total_pago' => $pago,
                    'paciente' => $fechamento->paciente,
                    'aviso' => 'Esta cirurgia já tem R$ '.number_format($pago, 2, ',', '').' lançado como pago. Cancelar NÃO apaga esse pagamento: ele continua '
                        .'lançado nesta cirurgia cancelada. Se for reagendar, remaneje o pagamento pra nova cirurgia depois. Deseja cancelar mesmo assim?',
                ];
            }
        }

        $antes = $fechamento->status;
        $fechamento->update(['status' => 'Cancelada']);
        $resultado = ['ok' => true, 'id_cirurgia' => $codigo, 'fechamento_atualizado' => true];

        $ag = $this->agendamentoParaSync($this->texto($dados, 'id_agendamento', 20), $fechamento->paciente);
        if ($ag !== null) {
            $ag->update(['status' => 'Cancelada']);
            $resultado['agendamento_id'] = $ag->codigo;
            $resultado['calendar'] = $this->google->excluir($ag);
        } else {
            $resultado['agendamento_id'] = null;
            $resultado['aviso'] = 'Nenhum agendamento futuro encontrado pra esse paciente (apenas Fechamento marcado).';
        }

        $this->audit->record('operacao_pinhabel.cirurgia.cancelada', $fechamento, before: ['status' => $antes], after: [
            'status' => 'Cancelada', 'agendamento' => $resultado['agendamento_id'], 'confirmou_pagamento' => ($dados['confirmar_pagamento'] ?? null) === true,
        ]);

        return $resultado;
    }

    /**
     * Editar cirurgia no Painel Central: o próximo agendamento da paciente, para preencher o modal.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function buscarAgendamentoLigado(array $dados): array
    {
        $this->exigir($dados, ['id_cirurgia']);
        $fechamento = FechamentoCirurgia::query()->where('codigo', (string) $this->texto($dados, 'id_cirurgia', 20))->first();
        if ($fechamento === null) {
            return ['encontrado' => false];
        }
        $ag = $this->agendamentoFuturo($fechamento->paciente);
        if ($ag === null) {
            return ['encontrado' => false, 'paciente' => $fechamento->paciente];
        }

        return [
            'encontrado' => true,
            'id_agendamento' => $ag->codigo,
            'data' => (string) $ag->data?->toDateString(),
            'horario' => (string) $ag->horario,
            'paciente' => $ag->paciente,
            'hospital' => (string) $ag->hospital,
            'procedimento' => (string) $ag->procedimento,
            'descricao' => (string) $ag->descricao,
            'observacoes' => (string) $ag->observacoes,
            'event_id' => (string) $ag->calendar_event_id,
        ];
    }

    /**
     * Fechamentos não cancelados da paciente (nome igual, sem diferenciar maiúscula), o mais recente primeiro.
     * O Painel cirúrgico usa para decidir se edita pelo fechamento ou só pela agenda.
     *
     * @return Collection<int, FechamentoCirurgia>
     */
    public function fechamentosDaPaciente(string $paciente): Collection
    {
        return $this->fechamentosAtivos($paciente)
            ->sortByDesc(fn (FechamentoCirurgia $f): string => (string) $f->data_fechamento?->toDateString())->values();
    }

    private function fechamento(string $codigo): FechamentoCirurgia
    {
        return FechamentoCirurgia::query()->where('codigo', $codigo)->first() ?? throw new AcaoRecusada('Cirurgia não encontrada: '.$codigo);
    }

    /**
     * acharAgendamentoParaSync do legado: com o código CG, só ele (ativo); sem código, o próximo
     * agendamento ativo da paciente. Código informado e não achado = nenhum (não pega homônima).
     */
    private function agendamentoParaSync(?string $codigo, string $paciente): ?AgendaCirurgica
    {
        if ($codigo !== null) {
            return AgendaCirurgica::query()->where('codigo', $codigo)->where('status', '!=', 'Cancelada')->first();
        }

        return $this->agendamentoFuturo($paciente);
    }

    /** Agendamento ativo da paciente (nome igual, sem diferenciar maiúscula) de hoje em diante, o mais próximo. */
    private function agendamentoFuturo(string $paciente): ?AgendaCirurgica
    {
        $alvo = self::norm($paciente);
        if ($alvo === '') {
            return null;
        }
        $hoje = self::hoje();

        return AgendaCirurgica::query()->where('status', '!=', 'Cancelada')->whereNotNull('data')->where('data', '>=', $hoje)
            ->orderBy('data')->orderBy('id')->get()
            ->first(fn (AgendaCirurgica $a): bool => self::norm($a->paciente) === $alvo);
    }

    /** @param array<string, mixed> $dados */
    private static function temNf(array $dados): bool
    {
        return array_intersect(['nota_fiscal', 'status_nf', 'valor_nf', 'data_envio_nf'], array_keys($dados)) !== [];
    }

    /** @return Collection<int, FechamentoCirurgia> fechamentos não cancelados com o mesmo nome (sem diferenciar maiúscula) */
    private function fechamentosAtivos(?string $paciente): Collection
    {
        if ($paciente === null) {
            return new Collection;
        }
        $alvo = mb_strtolower($paciente);

        return FechamentoCirurgia::query()->where('paciente', 'like', addcslashes($paciente, '%_\\'))->orderBy('id')->get()
            ->filter(fn (FechamentoCirurgia $f): bool => mb_strtolower($f->paciente) === $alvo && self::norm($f->status) !== 'cancelada')
            ->values()->toBase();
    }

    /** Data da cirurgia do legado: data vira AAAA-MM-DD; outro texto ("a combinar") fica como veio. */
    private function dataOuTexto(mixed $valor): ?string
    {
        $texto = trim(is_scalar($valor) ? (string) $valor : '');
        if ($texto === '') {
            return null;
        }
        if (mb_strlen($texto) > 60) {
            throw new AcaoRecusada('data_cirurgia: no máximo 60 caracteres');
        }

        try {
            return $this->data($texto);
        } catch (AcaoRecusada) {
            return $texto;
        }
    }
}
