<?php

namespace App\Modules\Operacao\Pinhabel\Legado\Acoes;

use App\Core\Audit\AuditLogger;
use App\Modules\Operacao\Pinhabel\Legado\AcaoRecusada;
use App\Modules\Operacao\Pinhabel\Models\DespesaFixa;
use App\Modules\Operacao\Pinhabel\Models\Saida;
use Illuminate\Support\Carbon;

/**
 * Saídas do caixa da Pinhabel (PB08), como o lib/financeiro.mjs da ponte dela: lançar,
 * listar, editar (só o que veio; vazio limpa) e cancelar (status "Cancelada", nada é apagado).
 * Saída não gera parcelas de cartão; quem espalha as parcelas pelos meses é a tela.
 */
final readonly class Saidas
{
    use Dados, Registros;

    public function __construct(private AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function despesa(array $dados): array
    {
        $this->exigir($dados, ['valor', 'forma_pagamento']);

        $chave = $this->texto($dados, 'chave', 20);
        if ($chave !== null && Saida::query()->where('chave', $chave)->exists()) {
            throw new AcaoRecusada('chave já usada: '.$chave);
        }

        $saida = Saida::query()->create([
            'chave' => $chave ?? $this->novaChave(Saida::class),
            'data' => $this->data($dados['data'] ?? null) ?? self::hoje(),
            'descricao' => $this->texto($dados, 'descricao'),
            'categoria' => $this->texto($dados, 'categoria'),
            'subcategoria' => $this->texto($dados, 'subcategoria'),
            'beneficiario' => $this->texto($dados, 'beneficiario'),
            'observacao' => $this->texto($dados, 'observacao', 2000),
            'valor' => $this->numeroBR($dados['valor']),
            'forma_pagamento' => $this->texto($dados, 'forma_pagamento', 60),
            'parcelas' => max(1, min(48, $this->inteiro($dados, 'parcelas', 1))),
            'mes_competencia' => $this->mes($dados['mes_competencia'] ?? null),
            'data_vencimento' => $this->data($dados['data_vencimento'] ?? null),
            'pendente_confirmacao' => self::sim($dados['pendente_confirmacao'] ?? false),
        ]);
        $this->audit->record('operacao_pinhabel.saida.criada', $saida, after: [
            'chave' => $saida->chave, 'beneficiario' => $saida->beneficiario, 'categoria' => $saida->categoria,
            'valor' => (float) $saida->valor, 'forma_pagamento' => $saida->forma_pagamento,
        ]);

        return ['ok' => true, 'linha' => $saida->public_id, 'chave' => $saida->chave];
    }

    /**
     * Todas as saídas (canceladas também: a tela mostra tachado). Os filtros da tela ficam na tela;
     * o servidor ainda aceita os antigos (período, subcategoria e busca na descrição).
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function listarSaidas(array $dados): array
    {
        $sub = self::norm($this->texto($dados, 'subcategoria'));
        $busca = self::norm($this->texto($dados, 'busca'));
        $de = $this->data($dados['dataInicio'] ?? null);
        $ate = $this->data($dados['dataFim'] ?? null);
        $fixas = DespesaFixa::query()->pluck('public_id', 'id');

        $itens = Saida::query()->orderByDesc('data')->orderByDesc('id')->get()
            ->filter(function (Saida $s) use ($sub, $busca, $de, $ate): bool {
                $data = $s->data?->toDateString();
                if (($s->descricao ?? '') === '' && $data === null) {
                    return false;
                }

                return ! ($de !== null && $data !== null && $data < $de)
                    && ! ($ate !== null && $data !== null && $data > $ate)
                    && ($sub === '' || self::norm($s->subcategoria) === $sub)
                    && ($busca === '' || str_contains(self::norm($s->descricao), $busca));
            })
            ->map(fn (Saida $s): array => [
                'linha' => $s->public_id,
                'data' => (string) $s->data?->toDateString(),
                'descricao' => (string) $s->descricao,
                'subcategoria' => (string) $s->subcategoria,
                'valor' => (float) $s->valor,
                'forma_pagamento' => (string) $s->forma_pagamento,
                'parcelas' => $s->parcelas,
                'chave' => $s->chave,
                'status' => $s->status,
                'categoria' => (string) $s->categoria,
                'beneficiario' => (string) $s->beneficiario,
                'observacao' => (string) $s->observacao,
                'mes_competencia' => (string) $s->mes_competencia?->format('Y-m'),
                'data_vencimento' => (string) $s->data_vencimento?->toDateString(),
                'despesa_fixa_id' => $s->despesa_fixa_id === null ? '' : (string) ($fixas[$s->despesa_fixa_id] ?? ''),
                'pendente_confirmacao' => $s->pendente_confirmacao,
            ])->values()->all();

        return ['ok' => true, 'itens' => $itens];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function atualizarSaida(array $dados): array
    {
        $this->exigir($dados, ['chave']);
        $saida = $this->saida($dados);

        $patch = [];
        if ($this->texto($dados, 'data', 20) !== null) {
            $patch['data'] = $this->data($dados['data']);
        }
        if ($this->texto($dados, 'descricao') !== null) {
            $patch['descricao'] = $this->texto($dados, 'descricao');
        }
        if (isset($dados['valor']) && $dados['valor'] !== '') {
            $patch['valor'] = $this->numeroBR($dados['valor']);
        }
        if ($this->texto($dados, 'forma_pagamento', 60) !== null) {
            $patch['forma_pagamento'] = $this->texto($dados, 'forma_pagamento', 60);
        }
        if (isset($dados['parcelas']) && $dados['parcelas'] !== '') {
            $patch['parcelas'] = max(1, min(48, $this->inteiro($dados, 'parcelas', 1)));
        }
        // Campos novos: mandar vazio limpa.
        foreach (['categoria' => 255, 'subcategoria' => 255, 'beneficiario' => 255, 'observacao' => 2000] as $campo => $max) {
            if (array_key_exists($campo, $dados)) {
                $patch[$campo] = $this->texto($dados, $campo, $max);
            }
        }
        if (array_key_exists('mes_competencia', $dados)) {
            $patch['mes_competencia'] = $this->mes($dados['mes_competencia']);
        }
        if (array_key_exists('data_vencimento', $dados)) {
            $patch['data_vencimento'] = $this->data($dados['data_vencimento']);
        }
        if (array_key_exists('pendente_confirmacao', $dados)) {
            $patch['pendente_confirmacao'] = self::sim($dados['pendente_confirmacao']);
        }

        $antes = $this->valores($saida, array_keys($patch));
        $saida->update($patch);
        $this->audit->record('operacao_pinhabel.saida.atualizada', $saida, before: $antes, after: $this->valores($saida, array_keys($patch)));

        return ['ok' => true, 'linha' => $saida->chave, 'atualizou' => array_keys($patch)];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function cancelarSaida(array $dados): array
    {
        $this->exigir($dados, ['chave']);
        $saida = $this->saida($dados);
        $antes = $saida->status;
        $saida->update(['status' => 'Cancelada']);
        $this->audit->record('operacao_pinhabel.saida.cancelada', $saida, before: ['status' => $antes], after: ['status' => 'Cancelada']);

        return ['ok' => true, 'linha' => $saida->chave];
    }

    /** @param array<string, mixed> $dados */
    private function saida(array $dados): Saida
    {
        $chave = (string) $this->texto($dados, 'chave', 20);

        return Saida::query()->where('chave', $chave)->first() ?? throw new AcaoRecusada('Saída não encontrada: '.$chave);
    }

    /** Mês de competência: "2026-12" (campo month) vira 2026-12-01; data BR ou ISO também vale. */
    private function mes(mixed $valor): ?string
    {
        $t = trim(is_scalar($valor) ? (string) $valor : '');
        if ($t === '') {
            return null;
        }

        return preg_match('/^\d{4}-\d{2}$/', $t) === 1 ? $this->data($t.'-01') : $this->data($t);
    }

    private static function sim(mixed $valor): bool
    {
        return $valor === true || (is_scalar($valor) && (string) $valor === 'true');
    }

    /**
     * Valores em texto para a auditoria (datas como dia, números como no banco).
     *
     * @param  list<string>  $campos
     * @return array<string, mixed>
     */
    private function valores(Saida $saida, array $campos): array
    {
        return collect($campos)->mapWithKeys(function (string $c) use ($saida): array {
            $v = $saida->getAttribute($c);

            return [$c => $v instanceof Carbon ? $v->toDateString() : $v];
        })->all();
    }
}
