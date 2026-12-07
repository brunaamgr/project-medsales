<?php

namespace App\Modules\Operacao\Pinhabel\Legado\Acoes;

use App\Core\Audit\AuditLogger;
use App\Modules\Operacao\Pinhabel\Legado\AcaoRecusada;
use App\Modules\Operacao\Pinhabel\Models\Catalogo;
use App\Modules\Operacao\Pinhabel\Models\EstoqueMovimento;
use App\Modules\Operacao\Pinhabel\Models\EstoqueMovimentoLog;
use App\Modules\Operacao\Pinhabel\Models\VendaProduto;

/**
 * Estoque de produtos da Pinhabel (PB05), como o lib/estoque.mjs da ponte dela: modelo razão,
 * uma linha por compra (Entrada) ou venda (Saida). Saldo = entradas - saídas por produto e
 * numeração. Compra se edita (com log por campo) e se exclui; saída só pela venda.
 */
final readonly class Estoque
{
    use Dados, Registros;

    /** Itens de uma compra de uma vez (Cinta P/M/G...). */
    private const MAX_ITENS = 50;

    public function __construct(private AuditLogger $audit) {}

    /**
     * Saldo atual por produto e numeração. Tamanho fora da lista do produto só aparece se o
     * saldo não for zero (resíduo de grafia antiga); tamanho oficial aparece mesmo zerado.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function listarEstoque(array $dados): array
    {
        $oficiais = [];
        foreach (Catalogo::query()->where('tipo', 'produtos')->get() as $c) {
            $oficiais[self::norm($c->nome)] = array_map(self::norm(...), self::lista($c->numeracoes));
        }

        $saldos = [];
        foreach (EstoqueMovimento::query()->orderBy('id')->get() as $m) {
            $k = $m->produto."\0".$m->numeracao;
            $saldos[$k] ??= ['produto' => trim($m->produto), 'numeracao' => trim($m->numeracao), 'qtd_atual' => 0, 'ultima_movimentacao' => ''];
            $saldos[$k]['qtd_atual'] += $m->tipo === 'Entrada' ? $m->quantidade : -$m->quantidade;
            $saldos[$k]['ultima_movimentacao'] = max($saldos[$k]['ultima_movimentacao'], $m->data->toDateString());
        }

        $itens = array_values(array_filter($saldos, function (array $it) use ($oficiais): bool {
            $lista = $oficiais[self::norm($it['produto'])] ?? [];

            return $lista === [] || in_array(self::norm($it['numeracao']), $lista, true) || $it['qtd_atual'] !== 0;
        }));
        usort($itens, fn (array $a, array $b): int => strcmp($a['produto'], $b['produto']) ?: strcmp($a['numeracao'], $b['numeracao']));

        return ['ok' => true, 'itens' => $itens];
    }

    /**
     * Histórico de entradas e saídas. Vendas fechadas sem movimento real (anteriores ao estoque)
     * aparecem como saídas só para consulta: não contam no saldo.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function listarMovimentosEstoque(array $dados): array
    {
        $itens = EstoqueMovimento::query()->get()->map(fn (EstoqueMovimento $m): array => $this->movimento($m) + ['tipo' => $m->tipo])->all();

        $comMovimento = [];
        foreach ($itens as $it) {
            if (preg_match('/^Venda /i', $it['origem']) === 1) {
                $comMovimento[$it['origem']] = true;
            }
        }
        // Orçamento em aberto não saiu do estoque, então não vira saída (o legado mostrava).
        foreach (VendaProduto::query()->where('orcamento', '!=', 'Em aberto')->get() as $v) {
            $origem = 'Venda '.$v->codigo;
            if (self::norm($v->status) === 'cancelada' || isset($comMovimento[$origem])) {
                continue;
            }
            $itens[] = [
                'id' => 'v-'.$v->public_id,
                'chave' => 'venda-'.$v->public_id,
                'produto' => (string) $v->produto,
                'numeracao' => (string) $v->numeracao,
                'tipo' => 'Saida',
                'quantidade' => 1,
                'data' => $v->data?->toDateString() ?? '',
                'origem' => $origem,
                'observacao' => (string) $v->paciente,
                'operador' => '',
            ];
        }

        return ['ok' => true, 'itens' => $this->filtrar($itens, $dados)];
    }

    /**
     * Tamanhos do produto: a lista do catálogo; sem lista, os já usados em movimentos e vendas.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function listarNumeracoesProduto(array $dados): array
    {
        $produto = $this->texto($dados, 'produto');
        if ($produto === null) {
            return ['ok' => true, 'numeracoes' => []];
        }

        $catalogo = Catalogo::query()->where('tipo', 'produtos')->where('nome', $produto)->first();
        $fixas = self::lista($catalogo?->numeracoes);
        if ($fixas !== []) {
            return ['ok' => true, 'numeracoes' => $fixas, 'fonte' => 'catalogo'];
        }

        $usadas = EstoqueMovimento::query()->where('produto', $produto)->pluck('numeracao')
            ->merge(VendaProduto::query()->where('produto', $produto)->pluck('numeracao'))
            ->map(fn (mixed $n): string => trim(is_scalar($n) ? (string) $n : ''))->filter()->unique()->sort()->values()->all();

        return ['ok' => true, 'numeracoes' => $usadas, 'fonte' => 'historico'];
    }

    /**
     * Compra: {produto, numeracao, quantidade} ou {produto, itens: [{numeracao, quantidade}]}.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function registrarCompraEstoque(array $dados): array
    {
        $produto = $this->texto($dados, 'produto') ?? throw new AcaoRecusada('produto obrigatório');
        $data = $this->data($dados['data'] ?? null) ?? self::hoje();

        if (is_array($dados['itens'] ?? null) && $dados['itens'] !== []) {
            if (count($dados['itens']) > self::MAX_ITENS) {
                throw new AcaoRecusada('itens demais numa compra');
            }
            $itens = [];
            foreach ($dados['itens'] as $it) {
                /** @var array<string, mixed> $it */
                $it = is_array($it) ? $it : [];
                $itens[] = ['numeracao' => $this->texto($it, 'numeracao', 60) ?? '', 'quantidade' => $this->quantidade($it['quantidade'] ?? null)];
            }
            $itens = array_values(array_filter($itens, fn (array $it): bool => $it['quantidade'] > 0));
        } else {
            $qtd = $this->quantidade($dados['quantidade'] ?? null);
            if ($qtd <= 0) {
                throw new AcaoRecusada('quantidade deve ser > 0');
            }
            $itens = [['numeracao' => $this->texto($dados, 'numeracao', 60) ?? '', 'quantidade' => $qtd]];
        }
        if ($itens === []) {
            throw new AcaoRecusada('informe ao menos 1 item com quantidade > 0');
        }

        $chaves = [];
        foreach ($itens as $it) {
            $mov = EstoqueMovimento::query()->create([
                'chave' => $this->novaChave(EstoqueMovimento::class),
                'produto' => $produto,
                'numeracao' => $it['numeracao'],
                'tipo' => 'Entrada',
                'quantidade' => $it['quantidade'],
                'data' => $data,
                'origem' => 'Compra',
                'observacao' => $this->texto($dados, 'observacao', 2000),
                'operador' => $this->operador(),
            ]);
            $chaves[] = $mov->chave;
            $this->audit->record('operacao_pinhabel.estoque.compra', $mov, after: [
                'produto' => $produto, 'numeracao' => $it['numeracao'], 'quantidade' => $it['quantidade'], 'data' => $data,
            ]);
        }

        return ['ok' => true, 'total' => count($chaves), 'chaves' => $chaves];
    }

    /**
     * Saída da venda de produto (registrarSaidaEstoque do legado). Estoque negativo não bloqueia.
     *
     * @param  array{produto: string, numeracao: string, quantidade: int, data: string, origem: string, observacao: string}  $s
     */
    public function registrarSaida(array $s): void
    {
        if (trim($s['produto']) === '' || $s['quantidade'] <= 0) {
            return;
        }
        EstoqueMovimento::query()->create([
            'chave' => $this->novaChave(EstoqueMovimento::class),
            'produto' => trim($s['produto']),
            'numeracao' => trim($s['numeracao']),
            'tipo' => 'Saida',
            'quantidade' => $s['quantidade'],
            'data' => $s['data'],
            'origem' => $s['origem'],
            'observacao' => $s['observacao'],
            'operador' => $this->operador(),
        ]);
    }

    /**
     * Compras (entradas), mais recentes primeiro, com o id para editar.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function listarCompras(array $dados): array
    {
        $itens = EstoqueMovimento::query()->where('tipo', 'Entrada')->get()->map(fn (EstoqueMovimento $m): array => $this->movimento($m))->all();

        return ['ok' => true, 'itens' => $this->filtrar($itens, $dados)];
    }

    /**
     * Edita quantidade, numeração, data ou observação de uma compra; uma linha de log por campo.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function atualizarCompraEstoque(array $dados): array
    {
        $mov = $this->compra($dados, 'compra não encontrada (ou é uma saída)');

        $novos = [];
        if (array_key_exists('quantidade', $dados)) {
            $novos['quantidade'] = (string) $this->quantidade($dados['quantidade']);
        }
        if (array_key_exists('numeracao', $dados)) {
            $novos['numeracao'] = $this->texto($dados, 'numeracao', 60) ?? '';
        }
        if (array_key_exists('data', $dados)) {
            $novos['data'] = $this->data($dados['data']) ?? throw new AcaoRecusada('data obrigatória');
        }
        if (array_key_exists('observacao', $dados)) {
            $novos['observacao'] = $this->texto($dados, 'observacao', 2000) ?? '';
        }

        $antigos = [
            'quantidade' => (string) $mov->quantidade,
            'numeracao' => $mov->numeracao,
            'data' => $mov->data->toDateString(),
            'observacao' => (string) $mov->observacao,
        ];
        $diffs = array_filter($novos, fn (string $v, string $campo): bool => $v !== $antigos[$campo], ARRAY_FILTER_USE_BOTH);
        if ($diffs === []) {
            return ['ok' => true, 'alterou' => 0, 'mensagem' => 'nada mudou'];
        }

        $mov->update(($diffs['observacao'] ?? null) === '' ? ['observacao' => null] + $diffs : $diffs);
        foreach ($diffs as $campo => $valor) {
            EstoqueMovimentoLog::query()->create([
                'movimento_id' => $mov->id, 'campo' => $campo, 'valor_antigo' => $antigos[$campo], 'valor_novo' => $valor, 'operador' => $this->operador(),
            ]);
        }
        $this->audit->record('operacao_pinhabel.estoque.compra_editada', $mov,
            before: array_intersect_key($antigos, $diffs), after: $diffs);

        return ['ok' => true, 'alterou' => count($diffs), 'campos' => array_keys($diffs)];
    }

    /**
     * Exclui uma compra lançada errado (nunca uma saída de venda); o saldo recalcula sozinho.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function excluirCompraEstoque(array $dados): array
    {
        $mov = $this->compra($dados, 'compra não encontrada (ou é uma saída de venda)');

        EstoqueMovimentoLog::query()->create([
            'movimento_id' => $mov->id,
            'campo' => 'EXCLUÍDA',
            'valor_antigo' => trim($mov->produto.' '.$mov->numeracao).' · '.$mov->quantidade.' un · '.$mov->data->toDateString(),
            'valor_novo' => '(removida)',
            'operador' => $this->operador(),
        ]);
        $this->audit->record('operacao_pinhabel.estoque.compra_excluida', $mov, before: [
            'produto' => $mov->produto, 'numeracao' => $mov->numeracao, 'quantidade' => $mov->quantidade, 'data' => $mov->data->toDateString(),
        ]);
        $mov->delete();

        return ['ok' => true, 'removida' => $mov->public_id];
    }

    /**
     * Alterações de uma compra, mais recentes primeiro.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function listarLogCompra(array $dados): array
    {
        $id = $this->texto($dados, 'id', 40);
        $mov = $id === null ? null : EstoqueMovimento::query()->where('public_id', $id)->first();
        if ($mov === null) {
            return ['ok' => true, 'itens' => []];
        }

        $itens = EstoqueMovimentoLog::query()->where('movimento_id', $mov->id)->orderByDesc('created_at')->orderByDesc('id')->get()
            ->map(fn (EstoqueMovimentoLog $l): array => [
                'campo' => $l->campo,
                'valor_antigo' => (string) $l->valor_antigo,
                'valor_novo' => (string) $l->valor_novo,
                'alterado_em' => $l->created_at?->toIso8601String() ?? '',
                'operador' => (string) $l->operador,
            ])->all();

        return ['ok' => true, 'itens' => $itens];
    }

    /** @param array<string, mixed> $dados */
    private function compra(array $dados, string $erro): EstoqueMovimento
    {
        $id = $this->texto($dados, 'id', 40) ?? throw new AcaoRecusada('id obrigatório');

        return EstoqueMovimento::query()->where('public_id', $id)->where('tipo', 'Entrada')->first() ?? throw new AcaoRecusada($erro);
    }

    /** @return array{id: string, chave: string, produto: string, numeracao: string, quantidade: int, data: string, origem: string, observacao: string, operador: string} */
    private function movimento(EstoqueMovimento $m): array
    {
        return [
            'id' => $m->public_id,
            'chave' => $m->chave,
            'produto' => $m->produto,
            'numeracao' => $m->numeracao,
            'quantidade' => $m->quantidade,
            'data' => $m->data->toDateString(),
            'origem' => (string) $m->origem,
            'observacao' => (string) $m->observacao,
            'operador' => (string) $m->operador,
        ];
    }

    /**
     * Filtros do legado (dataInicio, dataFim, produto contém), mais recentes primeiro.
     *
     * @template T of array{produto: string, data: string}
     *
     * @param  list<T>  $itens
     * @param  array<string, mixed>  $dados
     * @return list<T>
     */
    private function filtrar(array $itens, array $dados): array
    {
        $ini = $this->data($dados['dataInicio'] ?? null);
        $fim = $this->data($dados['dataFim'] ?? null);
        $produto = self::norm($dados['produto'] ?? null);

        $itens = array_values(array_filter($itens, fn (array $it): bool => ! ($ini !== null && $it['data'] !== '' && $it['data'] < $ini)
            && ! ($fim !== null && $it['data'] !== '' && $it['data'] > $fim)
            && ($produto === '' || str_contains(self::norm($it['produto']), $produto))));
        usort($itens, fn (array $a, array $b): int => strcmp($b['data'], $a['data']));

        return $itens;
    }

    /** Quantidade inteira (Number(v) || 0 do legado); negativa é recusada. */
    private function quantidade(mixed $valor): int
    {
        $n = is_numeric($valor) ? (int) round((float) $valor) : 0;
        if ($n < 0 || $n > 1000000) {
            throw new AcaoRecusada('quantidade inválida');
        }

        return $n;
    }

    /** @return list<string> "P, M,G" => ["P", "M", "G"] */
    private static function lista(?string $texto): array
    {
        return array_values(array_filter(array_map(trim(...), explode(',', (string) $texto)), fn (string $n): bool => $n !== ''));
    }
}
