<?php

namespace App\Modules\Operacao\Pinhabel\Legado\Acoes;

use App\Core\Audit\AuditLogger;
use App\Modules\Operacao\Pinhabel\Legado\AcaoRecusada;
use App\Modules\Operacao\Pinhabel\Models\Consulta;

/**
 * Consultas da Pinhabel (PB03), como o lib/agendamentos.mjs da ponte dela: nova consulta com
 * código CS, NF em cascata e, com reserva paga ou pagamento total, uma entrada por forma de
 * pagamento. A ação roda numa transação só (Despachante): consulta e entradas gravam juntas.
 * O envio para o Kommo do legado fica de fora (CRM é outro sistema da Pinhabel).
 * PB09: editar e cancelar pelo Painel Central.
 */
final readonly class Consultas
{
    use Dados, Registros;

    private const OBRIGATORIOS = ['paciente', 'data_consulta', 'consultora', 'tipo_atendimento'];

    public function __construct(private AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function novaConsulta(array $dados): array
    {
        $this->exigir($dados, self::OBRIGATORIOS);

        $paciente = self::nomeLegado($this->texto($dados, 'paciente') ?? '');
        $dataAgendamento = $this->data($dados['data_agendamento'] ?? null) ?? self::hoje();
        $nf = $this->nf($dados);
        $cadastro = $this->pacienteDoNome($paciente);

        $consulta = Consulta::query()->create([
            'codigo' => $this->proximoCodigo(Consulta::class, 'CS'),
            'paciente_id' => $cadastro?->id,
            'paciente' => $paciente,
            'data_agendamento' => $dataAgendamento,
            'data_consulta' => $this->data($dados['data_consulta']),
            'consultora' => $this->texto($dados, 'consultora'),
            'medico' => $this->texto($dados, 'medico') ?? 'Pinhabel',
            'tipo_atendimento' => $this->texto($dados, 'tipo_atendimento'),
            'reserva' => $this->texto($dados, 'reserva', 60),
            'tipo_consulta' => $this->texto($dados, 'tipo_consulta'),
            'local' => $this->texto($dados, 'local'),
            'valor_consulta' => $this->numeroBR($dados['valor_consulta'] ?? null),
        ] + $nf);

        $resultado = ['ok' => true, 'id_consulta' => $consulta->codigo, 'operador' => $this->operador()];

        // Reserva paga ou pagamento total: uma entrada por forma de pagamento, na data do agendamento.
        $reserva = self::norm($dados['reserva'] ?? null);
        $valorReserva = $this->numeroBR($dados['valor_reserva_pago'] ?? null);
        $total = str_contains($reserva, 'total');
        $pagamentos = (str_contains($reserva, 'paga') || $total) && $valorReserva > 0 ? $this->pagamentos($dados, $valorReserva) : [];
        if ($pagamentos !== []) {
            $tipoLancamento = $this->texto($dados, 'tipo_lancamento_reserva', 60) ?? ($total ? 'Total consulta' : 'Reserva consulta');
            foreach ($pagamentos as $p) {
                $this->lancarEntrada([
                    'id_paciente' => $cadastro?->codigo,
                    'id_referencia' => $consulta->codigo,
                    'data' => $dataAgendamento,
                    'paciente' => $paciente,
                    'origem' => $this->texto($dados, 'origem'),
                    'forma' => $p['forma'],
                    'parcelas' => $p['parcelas'],
                    'valor' => $p['valor'],
                    'tipo' => 'Consulta',
                    'tipo_lancamento' => $tipoLancamento,
                ]);
            }
            $resultado['reserva_entrada_gravada'] = true;
            $resultado['reserva_entradas_gravadas'] = count($pagamentos);
        }

        $this->audit->record('operacao_pinhabel.consulta.criada', $consulta, after: [
            'codigo' => $consulta->codigo,
            'tipo_consulta' => $consulta->tipo_consulta,
            'valor_consulta' => $consulta->valor_consulta,
            'reserva' => $dados['reserva'] ?? null,
            'entradas' => count($pagamentos),
        ]);

        return $resultado;
    }

    /**
     * Consultas não canceladas da paciente (mesmo nome, sem diferenciar maiúscula): a tela avisa
     * quando já existe uma na mesma data.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function buscarConsultasPaciente(array $dados): array
    {
        $paciente = $this->texto($dados, 'paciente');
        if ($paciente === null) {
            return ['ok' => true, 'itens' => []];
        }
        $alvo = mb_strtolower($paciente);

        $itens = Consulta::query()->where('paciente', 'like', addcslashes($paciente, '%_\\'))->orderBy('id')->get()
            ->filter(fn (Consulta $c): bool => mb_strtolower($c->paciente) === $alvo && self::norm($c->status) !== 'cancelada')
            ->map(fn (Consulta $c): array => [
                'id_consulta' => $c->codigo,
                'data' => $c->data_consulta?->toDateString() ?? '',
                'data_agendamento' => $c->data_agendamento?->toDateString() ?? '',
                'tipo_consulta' => (string) $c->tipo_consulta,
                'consultora' => (string) $c->consultora,
                'valor_consulta' => (float) $c->valor_consulta,
            ])->values()->all();

        return ['ok' => true, 'itens' => $itens];
    }

    /**
     * Painel Central: muda só o que veio; nos opcionais (reserva, tipo, local) mandar vazio limpa.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function atualizarConsulta(array $dados): array
    {
        $this->exigir($dados, ['id_consulta']);
        $consulta = $this->consulta($dados);

        $patch = [];
        if ($this->texto($dados, 'paciente') !== null) {
            $patch['paciente'] = $this->texto($dados, 'paciente');
        }
        foreach (['data_agendamento', 'data_consulta'] as $campo) {
            if ($this->texto($dados, $campo, 20) !== null) {
                $patch[$campo] = $this->data($dados[$campo]);
            }
        }
        foreach (['consultora', 'medico', 'tipo_atendimento'] as $campo) {
            if ($this->texto($dados, $campo) !== null) {
                $patch[$campo] = $this->texto($dados, $campo);
            }
        }
        foreach (['reserva' => 60, 'tipo_consulta' => 255, 'local' => 255] as $campo => $max) {
            if (array_key_exists($campo, $dados)) {
                $patch[$campo] = $this->texto($dados, $campo, $max);
            }
        }
        if (array_key_exists('status', $dados)) {
            $patch['status'] = $this->texto($dados, 'status', 30) ?? 'Ativa';
        }
        if (isset($dados['valor_consulta']) && $dados['valor_consulta'] !== '') {
            $patch['valor_consulta'] = $this->numeroBR($dados['valor_consulta']);
        }
        $atualizou = array_keys($patch);
        if (array_intersect(['nota_fiscal', 'status_nf', 'valor_nf', 'data_envio_nf'], array_keys($dados)) !== []) {
            $patch += $this->nf($dados);
            $atualizou = [...$atualizou, 'nota_fiscal', 'status_nf', 'data_envio_nf', 'valor_nf'];
        }

        $antes = array_intersect_key($consulta->only(array_keys($patch)), $patch);
        if ($patch !== []) {
            $consulta->update($patch);
        }
        $acao = self::norm($dados['status'] ?? null) === 'cancelada' ? 'cancelada' : 'atualizada';
        $this->audit->record('operacao_pinhabel.consulta.'.$acao, $consulta, before: $antes, after: $patch);

        return ['ok' => true, 'id_consulta' => $consulta->codigo, 'atualizou' => $atualizou];
    }

    /**
     * Cancelar = status "Cancelada"; as entradas da consulta continuam lançadas.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function cancelarConsulta(array $dados): array
    {
        $this->exigir($dados, ['id_consulta']);
        $consulta = $this->consulta($dados);
        $antes = $consulta->status;
        $consulta->update(['status' => 'Cancelada']);
        $this->audit->record('operacao_pinhabel.consulta.cancelada', $consulta, before: ['status' => $antes], after: ['status' => 'Cancelada']);

        return ['ok' => true, 'id_consulta' => $consulta->codigo];
    }

    /** @param array<string, mixed> $dados */
    private function consulta(array $dados): Consulta
    {
        $codigo = (string) $this->texto($dados, 'id_consulta', 20);

        return Consulta::query()->where('codigo', $codigo)->first() ?? throw new AcaoRecusada('Consulta não encontrada: '.$codigo);
    }
}
