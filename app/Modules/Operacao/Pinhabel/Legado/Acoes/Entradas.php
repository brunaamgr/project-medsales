<?php

namespace App\Modules\Operacao\Pinhabel\Legado\Acoes;

use App\Core\Audit\AuditLogger;
use App\Modules\Operacao\Pinhabel\Legado\AcaoRecusada;
use App\Modules\Operacao\Pinhabel\Models\Consulta;
use App\Modules\Operacao\Pinhabel\Models\Entrada;
use App\Modules\Operacao\Pinhabel\Models\FechamentoCirurgia;
use Illuminate\Support\Collection;

/**
 * Entradas do caixa da Pinhabel (PB07), como o lib/financeiro.mjs da ponte dela: lançar
 * recebimento (uma entrada por forma de pagamento), o que a paciente ainda deve (cirurgias e
 * consultas em aberto, as views vw_*_em_aberto do legado), histórico, edição, cancelamento
 * (status "Cancelada", nada é apagado) e a auditoria de vínculos. Como em produção, editar ou
 * cancelar não mexe nas parcelas futuras do cartão já geradas.
 */
final readonly class Entradas
{
    use Dados, Registros;

    /** Tipo da entrada => código que o vínculo deve ter (auditarInconsistencias do legado). */
    private const REGRAS = [
        'Consulta' => ['/^CS\d+$/', 'CS####'],
        'Cirurgia' => ['/^C\d+$/', 'C####'],
        'Produto' => ['/^PR\d+$/', 'PR####'],
        'Protocolo' => ['/^PT\d+$/', 'PT####'],
    ];

    public function __construct(private AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function recebimento(array $dados): array
    {
        // Duas formas ou mais: uma entrada por forma, cada uma com chave e parcelas próprias; a NF fica só na 1ª.
        if (isset($dados['pagamentos']) && is_array($dados['pagamentos']) && count($dados['pagamentos']) > 1) {
            if (count($dados['pagamentos']) > 10) {
                throw new AcaoRecusada('formas de pagamento demais');
            }
            $resultados = [];
            foreach (array_values($dados['pagamentos']) as $i => $p) {
                $p = is_array($p) ? $p : [];
                $um = ['forma_pagamento' => $p['forma'] ?? null, 'valor' => $p['valor'] ?? null, 'parcelas' => $p['parcelas'] ?? 1, 'chave' => ''] + $dados;
                unset($um['pagamentos']);
                if ($i > 0) {
                    $um = ['nota_fiscal' => '', 'status_nf' => '', 'valor_nf' => '', 'data_envio_nf' => ''] + $um;
                }
                $resultados[] = $this->umRecebimento($um);
            }

            return ['ok' => true, 'split' => true, 'entradas' => count($resultados), 'resultados' => $resultados];
        }

        return $this->umRecebimento($dados);
    }

    /**
     * Cirurgias fechadas da paciente com saldo (valor − entradas ativas vinculadas) acima de zero.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function cirurgiasEmAbertoPaciente(array $dados): array
    {
        $nome = self::norm($this->texto($dados, 'paciente'));
        if ($nome === '') {
            return ['ok' => true, 'cirurgias' => []];
        }

        $fechamentos = FechamentoCirurgia::query()->where('status', '!=', 'Cancelada')->get()
            ->filter(fn (FechamentoCirurgia $f): bool => self::norm($f->paciente) === $nome && trim($f->codigo) !== '');
        $pagos = $this->pagoPorReferencia($fechamentos->pluck('codigo'));

        $cirurgias = $fechamentos->map(function (FechamentoCirurgia $f) use ($pagos): array {
            $pago = $pagos[$f->codigo] ?? 0.0;

            return [
                'id_cirurgia' => $f->codigo,
                'valor' => (float) $f->valor,
                'data' => self::dataBR($f->data_cirurgia),
                'status' => $f->status,
                'total_pago' => $pago,
                'saldo' => round((float) $f->valor - $pago, 2),
            ];
        })->filter(fn (array $c): bool => $c['saldo'] > 0)
            ->sortByDesc(fn (array $c): string => self::iso($c['data']))->values()->all();

        return ['ok' => true, 'cirurgias' => $cirurgias];
    }

    /**
     * Consultas da paciente (não canceladas, com valor) com saldo acima de R$ 0,01.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function consultasEmAbertoPaciente(array $dados): array
    {
        $nome = self::norm($this->texto($dados, 'paciente'));
        if ($nome === '') {
            return ['ok' => true, 'consultas' => []];
        }

        $lista = Consulta::query()->where('status', '!=', 'Cancelada')->get()
            ->filter(fn (Consulta $c): bool => self::norm($c->paciente) === $nome);
        $pagos = $this->pagoPorReferencia($lista->pluck('codigo'));

        $consultas = $lista->map(function (Consulta $c) use ($pagos): array {
            $valor = (float) $c->valor_consulta;
            $pago = $pagos[$c->codigo] ?? 0.0;

            return [
                'id_consulta' => $c->codigo,
                'valor' => $valor,
                'data' => (string) $c->data_consulta?->toDateString(),
                'tipo' => (string) $c->tipo_consulta,
                'total_pago' => $pago,
                'saldo' => round(max(0, $valor - $pago), 2),
            ];
        })->filter(fn (array $c): bool => $c['saldo'] > 0.01 && $c['valor'] > 0)
            ->sortByDesc('data')->values()->all();

        return ['ok' => true, 'consultas' => $consultas];
    }

    /**
     * Todas as entradas (canceladas também: a tela mostra tachado). Tipo exato e paciente por
     * trecho do nome; o período a tela filtra (o fluxo de caixa espalha as parcelas pelos meses).
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function listarEntradas(array $dados): array
    {
        $tipo = self::norm($this->texto($dados, 'tipo', 40));
        $paciente = self::norm($this->texto($dados, 'paciente'));
        $de = $this->data($dados['dataInicio'] ?? null);
        $ate = $this->data($dados['dataFim'] ?? null);

        $itens = Entrada::query()->orderByDesc('data')->orderByDesc('id')->get()
            ->filter(function (Entrada $e) use ($tipo, $paciente, $de, $ate): bool {
                $data = $e->data?->toDateString();
                if (($e->paciente ?? '') === '' && $data === null) {
                    return false;
                }

                return ! ($de !== null && $data !== null && $data < $de)
                    && ! ($ate !== null && $data !== null && $data > $ate)
                    && ($tipo === '' || self::norm($e->tipo) === $tipo)
                    && ($paciente === '' || str_contains(self::norm($e->paciente), $paciente));
            })
            ->map(fn (Entrada $e): array => $this->linha($e))->values()->all();

        return ['ok' => true, 'itens' => $itens];
    }

    /**
     * Muda só os campos enviados (e o bloco de NF inteiro, se veio algum campo dele).
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function atualizarEntrada(array $dados): array
    {
        $this->exigir($dados, ['chave']);
        $entrada = $this->entrada($dados);

        $patch = [];
        if (array_key_exists('id_referencia', $dados)) {
            $patch['id_referencia'] = $this->texto($dados, 'id_referencia', 20);
        }
        if ($this->texto($dados, 'data', 20) !== null) {
            $patch['data'] = $this->data($dados['data']);
        }
        if ($this->texto($dados, 'paciente') !== null) {
            $patch['paciente'] = $this->texto($dados, 'paciente');
        }
        if (array_key_exists('status', $dados)) {
            $patch['status'] = $this->texto($dados, 'status', 20) ?? 'Ativa';
        }
        if ($this->texto($dados, 'forma_pagamento', 60) !== null) {
            $patch['forma_pagamento'] = $this->texto($dados, 'forma_pagamento', 60);
        }
        if (isset($dados['parcelas']) && $dados['parcelas'] !== '') {
            $patch['parcelas'] = max(1, min(48, $this->inteiro($dados, 'parcelas', 1)));
        }
        if (isset($dados['valor']) && $dados['valor'] !== '') {
            $patch['valor'] = $this->numeroBR($dados['valor']);
        }
        if ($this->texto($dados, 'tipo', 40) !== null) {
            $patch['tipo'] = $this->texto($dados, 'tipo', 40);
        }
        foreach (['tipo_lancamento' => 120, 'origem' => 255] as $campo => $max) {
            if (array_key_exists($campo, $dados)) {
                $patch[$campo] = $this->texto($dados, $campo, $max);
            }
        }
        if (array_intersect(['nota_fiscal', 'status_nf', 'valor_nf', 'data_envio_nf'], array_keys($dados)) !== []) {
            $patch += $this->nf($dados);
        }

        $antes = array_intersect_key($entrada->only(array_keys($patch)), $patch);
        $entrada->update($patch);
        $acao = self::norm($dados['status'] ?? null) === 'cancelada' ? 'cancelada' : 'atualizada';
        $this->audit->record('operacao_pinhabel.entrada.'.$acao, $entrada, before: $antes, after: $patch);

        $atualizou = array_keys($patch);
        if (array_key_exists('nf_solicitada', $patch)) {
            $atualizou = [...array_diff($atualizou, ['nf_solicitada', 'status_nf', 'valor_nf', 'data_envio_nf']), 'nota_fiscal', 'status_nf', 'data_envio_nf', 'valor_nf'];
        }

        return ['ok' => true, 'linha' => $entrada->chave, 'atualizou' => $atualizou];
    }

    /**
     * Cancelar = status "Cancelada"; a entrada continua no histórico e sai das somas.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function cancelarEntrada(array $dados): array
    {
        $this->exigir($dados, ['chave']);
        $entrada = $this->entrada($dados);
        $antes = $entrada->status;
        $entrada->update(['status' => 'Cancelada']);
        $this->audit->record('operacao_pinhabel.entrada.cancelada', $entrada, before: ['status' => $antes], after: ['status' => 'Cancelada']);

        return ['ok' => true, 'linha' => $entrada->chave];
    }

    /**
     * Só leitura: entradas ativas com tipo e código vinculado que não combinam, e as sem vínculo.
     *
     * @return array<string, mixed>
     */
    public function auditarInconsistencias(): array
    {
        $inconsistentes = [];
        $semVinculo = [];
        foreach (Entrada::query()->where('status', 'Ativa')->orderBy('id')->get() as $e) {
            $tipo = trim((string) $e->tipo);
            if (! isset(self::REGRAS[$tipo])) {
                continue;
            }
            $ref = trim((string) $e->id_referencia);
            $item = [
                'chave' => $e->chave, 'id_paciente' => (string) $e->id_paciente, 'paciente' => (string) $e->paciente,
                'data' => (string) $e->data?->toDateString(), 'valor' => (float) $e->valor,
                'tipo' => $tipo, 'tipo_lancamento' => (string) $e->tipo_lancamento, 'id_referencia' => $ref,
            ];
            if ($ref === '') {
                $semVinculo[] = $item;
            } elseif (preg_match(self::REGRAS[$tipo][0], $ref) !== 1) {
                $inconsistentes[] = $item + ['esperado' => self::REGRAS[$tipo][1]];
            }
        }
        $ordem = fn (array $a, array $b): int => strcmp($a['paciente'], $b['paciente']) ?: strcmp($a['data'], $b['data']);
        usort($inconsistentes, $ordem);
        usort($semVinculo, $ordem);

        return ['ok' => true, 'inconsistentes' => $inconsistentes, 'sem_vinculo' => $semVinculo];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    private function umRecebimento(array $dados): array
    {
        $this->exigir($dados, ['paciente', 'forma_pagamento', 'valor']);

        $nomeTela = (string) $this->texto($dados, 'paciente');
        $idPaciente = $this->pacienteDoNome($nomeTela)?->codigo;
        $idRef = $this->texto($dados, isset($dados['id_referencia']) ? 'id_referencia' : 'id_cirurgia', 20);
        $tipo = $this->texto($dados, 'tipo', 40) ?? self::tipoDoLancamento($dados['tipo_lancamento'] ?? null) ?? self::tipoDoCodigo($idRef);

        $chave = $this->texto($dados, 'chave', 20);
        if ($chave !== null && Entrada::query()->where('chave', $chave)->exists()) {
            throw new AcaoRecusada('chave já usada: '.$chave);
        }

        $entrada = Entrada::query()->create([
            'chave' => $chave ?? $this->novaChave(),
            'id_paciente' => $idPaciente,
            'id_referencia' => $idRef,
            'data' => $this->data($dados['data'] ?? null) ?? self::hoje(),
            'paciente' => self::nomeLegado($nomeTela),
            'origem' => $this->texto($dados, 'origem', 255),
            'forma_pagamento' => $this->texto($dados, 'forma_pagamento', 60),
            'parcelas' => max(1, min(48, $this->inteiro($dados, 'parcelas', 1))),
            'valor' => $this->numeroBR($dados['valor']),
            'tipo' => $tipo,
            'tipo_lancamento' => $this->texto($dados, 'tipo_lancamento', 120),
        ] + $this->nf($dados));

        $geradas = $this->gerarParcelasCartao($entrada);
        $this->audit->record('operacao_pinhabel.entrada.criada', $entrada, after: [
            'chave' => $entrada->chave, 'id_referencia' => $idRef, 'valor' => (float) $entrada->valor,
            'forma_pagamento' => $entrada->forma_pagamento, 'tipo_lancamento' => $entrada->tipo_lancamento,
        ]);

        return ['ok' => true, 'linha' => $entrada->public_id, 'id_paciente' => (string) $idPaciente, 'chave' => $entrada->chave, 'parcelas_cartao' => ['geradas' => $geradas]];
    }

    /** @param array<string, mixed> $dados */
    private function entrada(array $dados): Entrada
    {
        $chave = (string) $this->texto($dados, 'chave', 20);

        return Entrada::query()->where('chave', $chave)->first() ?? throw new AcaoRecusada('Entrada não encontrada: '.$chave);
    }

    /**
     * Soma das entradas não canceladas de cada código.
     *
     * @param  Collection<int, string>  $codigos
     * @return array<string, float>
     */
    private function pagoPorReferencia(Collection $codigos): array
    {
        if ($codigos->isEmpty()) {
            return [];
        }

        return Entrada::query()->where('status', '!=', 'Cancelada')->whereIn('id_referencia', $codigos->unique()->values()->all())->get()
            ->groupBy('id_referencia')
            ->map(fn (Collection $g): float => round($g->sum(fn (Entrada $e): float => (float) $e->valor), 2))
            ->all();
    }

    /** @return array<string, mixed> */
    public function linha(Entrada $e): array
    {
        return [
            'linha' => $e->public_id,
            'id_paciente' => (string) $e->id_paciente,
            'id_referencia' => (string) $e->id_referencia,
            'data' => (string) $e->data?->toDateString(),
            'paciente' => (string) $e->paciente,
            'origem' => (string) $e->origem,
            'forma_pagamento' => (string) $e->forma_pagamento,
            'parcelas' => $e->parcelas,
            'valor' => (float) $e->valor,
            'chave' => $e->chave,
            'tipo' => (string) $e->tipo,
            'status' => $e->status,
            'tipo_lancamento' => (string) $e->tipo_lancamento,
            'nota_fiscal' => (string) $e->nf_solicitada,
            'status_nf' => (string) $e->status_nf,
            'data_envio_nf' => (string) $e->data_envio_nf?->toDateString(),
            'valor_nf' => (float) $e->valor_nf,
        ];
    }

    /** broadDoTipoLancamento do legado: "Reserva consulta" => Consulta, e assim por diante. */
    private static function tipoDoLancamento(mixed $lancamento): ?string
    {
        $t = self::norm($lancamento);
        foreach (['consulta' => 'Consulta', 'cirurgia' => 'Cirurgia', 'protocolo' => 'Protocolo', 'produto' => 'Produto'] as $trecho => $tipo) {
            if ($t !== '' && str_contains($t, $trecho)) {
                return $tipo;
            }
        }

        return null;
    }

    private static function tipoDoCodigo(?string $ref): ?string
    {
        foreach (['/^C\d+$/i' => 'Cirurgia', '/^CS\d+$/i' => 'Consulta', '/^PR\d+$/i' => 'Produto', '/^PT\d+$/i' => 'Protocolo'] as $regra => $tipo) {
            if ($ref !== null && preg_match($regra, $ref) === 1) {
                return $tipo;
            }
        }

        return null;
    }

    /** A data da cirurgia é texto (data ou "a combinar"); data ISO vai em dd/mm/aaaa, como o isoToDataBR. */
    private static function dataBR(?string $valor): string
    {
        $t = trim((string) $valor);

        return preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $t, $m) === 1 ? $m[3].'/'.$m[2].'/'.$m[1] : $t;
    }

    private static function iso(string $valor): string
    {
        return preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $valor, $m) === 1 ? $m[3].'-'.$m[2].'-'.$m[1] : $valor;
    }
}
