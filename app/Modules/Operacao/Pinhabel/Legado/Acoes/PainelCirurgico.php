<?php

namespace App\Modules\Operacao\Pinhabel\Legado\Acoes;

use App\Core\Audit\AuditLogger;
use App\Modules\Operacao\Pinhabel\Legado\AcaoRecusada;
use App\Modules\Operacao\Pinhabel\Legado\GoogleAgenda;
use App\Modules\Operacao\Pinhabel\Models\AgendaCirurgica;
use App\Modules\Operacao\Pinhabel\Models\PedidoCirurgia;

/**
 * Painel cirúrgico da Pinhabel (PB09), como o lib/agendamentos.mjs da ponte dela: a agenda das
 * cirurgias para a consultora (editar e cancelar) e os pedidos de cirurgia (código PC).
 * Editar ou cancelar pela agenda segue o Painel Central quando a paciente tem cirurgia fechada
 * ativa; sem fechamento, mexe só na agenda.
 */
final readonly class PainelCirurgico
{
    use Dados, Registros;

    public function __construct(private AuditLogger $audit, private Cirurgias $cirurgias, private GoogleAgenda $google) {}

    /**
     * Agenda dos médicos (PB16), como a vw_agenda_medicos da Pinhabel: sem as canceladas e só com o que a tela mostra.
     *
     * @return array<string, mixed>
     */
    public function listarAgendaMedicos(): array
    {
        $cirurgias = AgendaCirurgica::query()->whereNotNull('data')->where('status', '!=', 'Cancelada')->orderBy('data')->orderBy('horario')->get()
            ->map(fn (AgendaCirurgica $a): array => [
                'data' => (string) $a->data?->toDateString(),
                'horario' => (string) $a->horario,
                'paciente' => $a->paciente,
                'telefone' => (string) $a->telefone,
                'convenio' => (string) $a->convenio,
                'hospital' => (string) $a->hospital,
                'procedimento' => (string) $a->procedimento,
                'descricao' => (string) $a->descricao,
                'observacoes' => (string) $a->observacoes,
            ])->values()->all();

        return ['ok' => true, 'total' => count($cirurgias), 'cirurgias' => $cirurgias];
    }

    /** @return array<string, mixed> */
    public function listarAgendaConsultora(): array
    {
        $itens = AgendaCirurgica::query()->orderBy('data')->orderBy('id')->get()
            ->filter(fn (AgendaCirurgica $a): bool => trim($a->paciente) !== '' || $a->data !== null)
            ->map(fn (AgendaCirurgica $a): array => [
                'id_agendamento' => $a->codigo,
                'data' => (string) $a->data?->toDateString(),
                'horario' => (string) $a->horario,
                'paciente' => $a->paciente,
                'convenio' => (string) $a->convenio,
                'hospital' => (string) $a->hospital,
                'procedimento' => (string) $a->procedimento,
                'descricao' => (string) $a->descricao,
                'observacoes' => (string) $a->observacoes,
                'status' => $a->status,
                'cancelada' => self::norm($a->status) === 'cancelada',
            ])->values()->all();

        return ['ok' => true, 'itens' => $itens];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function atualizarPelaAgenda(array $dados): array
    {
        $ag = $this->agendamento($dados);
        $novaData = $this->texto($dados, 'data', 20) !== null ? $this->data($dados['data']) : null;
        $campos = ['horario' => 20, 'paciente' => 255, 'convenio' => 120, 'hospital' => 255, 'procedimento' => 255, 'descricao' => 5000, 'observacoes' => 5000];

        $fechamento = $this->cirurgias->fechamentosDaPaciente($ag->paciente)->first();
        if ($fechamento !== null) {
            $payload = ['id_cirurgia' => $fechamento->codigo, 'id_agendamento' => $ag->codigo];
            if ($novaData !== null) {
                $payload['data_cirurgia'] = $novaData;
            }
            foreach (array_keys($campos) as $campo) {
                if (array_key_exists($campo, $dados)) {
                    $payload[$campo] = $this->texto($dados, $campo, $campos[$campo]) ?? '';
                }
            }

            return ['ok' => true, 'via' => 'painel+agenda+calendar'] + $this->cirurgias->atualizarCirurgia($payload);
        }

        $patch = [];
        if ($novaData !== null) {
            $patch['data'] = $novaData;
        }
        foreach ($campos as $campo => $max) {
            if (array_key_exists($campo, $dados)) {
                $patch[$campo] = $this->texto($dados, $campo, $max);
            }
        }
        foreach (['paciente', 'convenio'] as $obrigatorio) {
            if (array_key_exists($obrigatorio, $patch) && $patch[$obrigatorio] === null) {
                $patch[$obrigatorio] = '';
            }
        }
        $antes = array_map(fn (mixed $v): mixed => $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : $v, $ag->only(array_keys($patch)));
        if ($patch !== []) {
            $ag->update($patch);
        }
        $this->audit->record('operacao_pinhabel.agendamento.atualizado', $ag, before: $antes, after: $patch);

        return ['ok' => true, 'via' => 'agenda'];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function cancelarPelaAgenda(array $dados): array
    {
        $ag = $this->agendamento($dados);
        if (self::norm($ag->status) === 'cancelada') {
            return ['ok' => true, 'ja_cancelada' => true];
        }

        $fechamento = $this->cirurgias->fechamentosDaPaciente($ag->paciente)->first();
        if ($fechamento !== null) {
            $r = $this->cirurgias->cancelarCirurgia([
                'id_cirurgia' => $fechamento->codigo, 'id_agendamento' => $ag->codigo,
                'confirmar_pagamento' => ($dados['confirmar_pagamento'] ?? null) === true,
            ]);

            return ($r['precisa_confirmar'] ?? false) === true ? $r : ['ok' => true, 'sincronizado' => 'painel+agenda+calendar'] + $r;
        }

        $ag->update(['status' => 'Cancelada']);
        $this->audit->record('operacao_pinhabel.agendamento.cancelado', $ag, after: ['status' => 'Cancelada']);

        return ['ok' => true, 'sincronizado' => 'agenda', 'calendar' => $this->google->excluir($ag)];
    }

    /** @return array<string, mixed> */
    public function listarPedidosCirurgia(): array
    {
        $itens = PedidoCirurgia::query()->orderByDesc('data_pedido')->orderByDesc('created_at')->orderByDesc('id')->get()
            ->map(fn (PedidoCirurgia $p): array => [
                'id' => $p->public_id,
                'codigo' => $p->codigo,
                'data_pedido' => (string) $p->data_pedido?->toDateString(),
                'paciente' => $p->paciente,
                'convenio' => (string) $p->convenio,
                'status' => $p->status,
                'consultora' => (string) $p->consultora,
                'observacoes' => (string) $p->observacoes,
                'historico' => (string) $p->historico,
                'concluido' => $p->concluido,
            ])->values()->all();

        return ['ok' => true, 'itens' => $itens];
    }

    /**
     * Pedido novo com o próximo código PC; a consultora é quem está logada.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function criarPedidoCirurgia(array $dados): array
    {
        $paciente = $this->texto($dados, 'paciente') ?? throw new AcaoRecusada('paciente obrigatório');

        $pedido = PedidoCirurgia::query()->create([
            'codigo' => $this->proximoCodigo(PedidoCirurgia::class, 'PC'),
            'data_pedido' => $this->data($dados['data_pedido'] ?? null) ?? self::hoje(),
            'paciente' => $paciente,
            'convenio' => $this->texto($dados, 'convenio', 120),
            'status' => $this->texto($dados, 'status', 60) ?? 'Aguardando aprovação',
            'consultora' => $this->operador() ?? $this->texto($dados, 'consultora'),
            'observacoes' => $this->texto($dados, 'observacoes', 5000),
        ]);
        $this->audit->record('operacao_pinhabel.pedido_cirurgia.criado', $pedido, after: [
            'codigo' => $pedido->codigo, 'convenio' => $pedido->convenio, 'status' => $pedido->status,
        ]);

        return ['ok' => true, 'codigo' => $pedido->codigo];
    }

    /**
     * Muda só o que veio (status, paciente, convênio, data, observações, histórico, concluído).
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function atualizarPedidoCirurgia(array $dados): array
    {
        $id = $this->texto($dados, 'id', 40);
        $codigo = $this->texto($dados, 'codigo', 20);
        if ($id === null && $codigo === null) {
            throw new AcaoRecusada('id ou codigo obrigatório');
        }
        $pedido = PedidoCirurgia::query()->where($id !== null ? 'public_id' : 'codigo', $id ?? $codigo)->first()
            ?? throw new AcaoRecusada('Pedido não encontrado: '.($id ?? $codigo));

        $patch = [];
        if (array_key_exists('status', $dados)) {
            $patch['status'] = $this->texto($dados, 'status', 60) ?? '';
        }
        if (array_key_exists('paciente', $dados)) {
            $patch['paciente'] = $this->texto($dados, 'paciente') ?? '';
        }
        if (array_key_exists('convenio', $dados)) {
            $patch['convenio'] = $this->texto($dados, 'convenio', 120);
        }
        if (array_key_exists('data_pedido', $dados)) {
            $patch['data_pedido'] = $this->data($dados['data_pedido']);
        }
        foreach (['observacoes', 'historico'] as $campo) {
            if (array_key_exists($campo, $dados)) {
                $patch[$campo] = $this->texto($dados, $campo, 20000);
            }
        }
        if (array_key_exists('concluido', $dados)) {
            $patch['concluido'] = $dados['concluido'] === true || $dados['concluido'] === 'true';
        }
        if ($patch === []) {
            return ['ok' => true, 'alterou' => 0];
        }

        $antes = array_map(fn (mixed $v): mixed => $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : $v, $pedido->only(array_keys($patch)));
        $pedido->update($patch);
        $this->audit->record('operacao_pinhabel.pedido_cirurgia.atualizado', $pedido, before: $antes, after: $patch);

        return ['ok' => true];
    }

    /** @param array<string, mixed> $dados */
    private function agendamento(array $dados): AgendaCirurgica
    {
        $codigo = $this->texto($dados, 'id_agendamento', 20) ?? $this->texto($dados, 'codigo', 20)
            ?? throw new AcaoRecusada('id_agendamento obrigatório');

        return AgendaCirurgica::query()->where('codigo', $codigo)->first() ?? throw new AcaoRecusada('agendamento não encontrado: '.$codigo);
    }
}
