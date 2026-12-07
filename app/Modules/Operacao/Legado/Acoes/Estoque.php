<?php

namespace App\Modules\Operacao\Legado\Acoes;

use App\Core\Audit\AuditLogger;
use App\Modules\Operacao\Legado\AcaoRecusada;
use App\Modules\Operacao\Models\Legado\EstoqueMovimento;
use App\Modules\Operacao\Models\Legado\EstoqueProduto;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Ações de Baixa de estoque e Estoque (lotes) (MC07). O saldo é o da view do legado
 * (operacao_estoque_saldo): por produto + lote + validade, entradas menos saídas.
 */
final readonly class Estoque
{
    use Dados;

    public function __construct(private AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function listarCatalogoEstoque(array $dados): array
    {
        $query = EstoqueProduto::query()->where('ativo', true)->orderBy('nome');
        if (($categoria = $this->categoria($dados, false)) !== null) {
            $query->where('categoria', $categoria);
        }
        $itens = $query->get()->map(fn (EstoqueProduto $p): array => [
            'linha' => $p->public_id,
            'nome' => $p->nome,
            'categoria' => $p->categoria,
            'unidadeMedida' => $p->unidade_medida ?: 'un',
            'estoqueMinimo' => (float) $p->estoque_minimo,
            'ativo' => $p->ativo,
            'observacao' => $p->observacao ?? '',
        ])->all();

        return ['itens' => $itens, 'total' => count($itens)];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function cadastrarProdutoEstoque(array $dados): array
    {
        $nome = $this->texto($dados, 'nome') ?? throw new AcaoRecusada('nome obrigatório');
        $categoria = $this->categoria($dados, true) ?? throw new AcaoRecusada('categoria deve ser produto, insumo ou injetavel');
        $this->recusarRepetido($nome, $categoria);

        $produto = EstoqueProduto::query()->create([
            'nome' => $nome,
            'categoria' => $categoria,
            'unidade_medida' => $this->texto($dados, 'unidadeMedida', 20) ?? 'un',
            'estoque_minimo' => max(0, $this->valor($dados, 'estoqueMinimo') ?? 0),
            'ativo' => true,
            'observacao' => $this->texto($dados, 'observacao', 2000),
            'operador' => $this->operador(),
        ]);
        $this->audit->record('operacao.estoque.produto_cadastrado', $produto, after: ['nome' => $nome, 'categoria' => $categoria]);

        return ['ok' => true, 'linha' => $produto->public_id];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function atualizarProdutoEstoque(array $dados): array
    {
        $produto = $this->produto($dados);
        $mudancas = [];
        if (isset($dados['nome'])) {
            $mudancas['nome'] = $this->texto($dados, 'nome') ?? throw new AcaoRecusada('nome obrigatório');
        }
        if (isset($dados['categoria'])) {
            $mudancas['categoria'] = $this->categoria($dados, true) ?? throw new AcaoRecusada('categoria deve ser produto, insumo ou injetavel');
        }
        if (isset($dados['unidadeMedida'])) {
            $mudancas['unidade_medida'] = $this->texto($dados, 'unidadeMedida', 20) ?? 'un';
        }
        if (isset($dados['estoqueMinimo'])) {
            $mudancas['estoque_minimo'] = max(0, $this->valor($dados, 'estoqueMinimo') ?? 0);
        }
        if (isset($dados['ativo'])) {
            $mudancas['ativo'] = (bool) $dados['ativo'];
        }
        if (isset($dados['observacao'])) {
            $mudancas['observacao'] = $this->texto($dados, 'observacao', 2000);
        }
        if ($mudancas === []) {
            throw new AcaoRecusada('nada pra atualizar');
        }
        if (isset($mudancas['nome']) || isset($mudancas['categoria'])) {
            $this->recusarRepetido($mudancas['nome'] ?? $produto->nome, $mudancas['categoria'] ?? $produto->categoria, $produto->id);
        }

        $produto->update($mudancas);
        $this->audit->record('operacao.estoque.produto_atualizado', $produto, after: ['campos' => array_keys($mudancas)]);

        return ['ok' => true];
    }

    /**
     * Remover só desativa: os movimentos do produto continuam.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function removerProdutoEstoque(array $dados): array
    {
        $produto = $this->produto($dados);
        $produto->update(['ativo' => false]);
        $this->audit->record('operacao.estoque.produto_desativado', $produto);

        return ['ok' => true];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function entrarEstoque(array $dados): array
    {
        return $this->lancar($dados, 'Entrada');
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function saidaEstoque(array $dados): array
    {
        return $this->lancar($dados, 'Saida');
    }

    /**
     * Saldo por produto + lote + validade (entradas menos saídas), com o catálogo ativo e o custo das entradas.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function listarSaldoEstoque(array $dados): array
    {
        $catalogo = EstoqueProduto::query()->where('ativo', true)->get()->keyBy(fn (EstoqueProduto $p): string => Str::lower($p->nome));
        $grupos = [];
        foreach (EstoqueMovimento::query()->orderBy('id')->get() as $m) {
            $chave = Str::lower($m->produto).'|'.($m->lote ?? '').'|'.($m->validade ?? '');
            $g = $grupos[$chave] ?? ['produto' => $m->produto, 'lote' => $m->lote, 'validade' => $m->validade, 'categoria' => $m->categoria, 'qtd' => 0.0, 'ultima' => null, 'custos' => []];
            $g['qtd'] += ($m->tipo === 'Entrada' ? 1 : -1) * (float) $m->quantidade;
            $g['ultima'] = max((string) $g['ultima'], (string) $m->data) ?: null;
            if ($m->tipo === 'Entrada' && $m->custo_unitario !== null) {
                $g['custos'][] = (float) $m->custo_unitario;
            }
            $grupos[$chave] = $g;
        }

        $filtro = $this->categoria($dados, false);
        $itens = [];
        foreach ($grupos as $g) {
            $item = $catalogo[Str::lower($g['produto'])] ?? null;
            $categoria = $item !== null ? $item->categoria : ($g['categoria'] ?? '');
            if ($filtro !== null && $categoria !== $filtro) {
                continue;
            }
            $itens[] = [
                'produto' => $g['produto'],
                'categoria' => $categoria,
                'unidade' => $item !== null ? ($item->unidade_medida ?: 'un') : 'un',
                'estoqueMinimo' => $item !== null ? (float) $item->estoque_minimo : 0.0,
                'catalogoId' => $item?->public_id,
                'lote' => $g['lote'] ?? '',
                'validade' => $g['validade'] ?? '',
                'qtdAtual' => round($g['qtd'], 2),
                'ultimaMovimentacao' => $g['ultima'] ?? '',
                'custoMin' => $g['custos'] === [] ? null : min($g['custos']),
                'custoMax' => $g['custos'] === [] ? null : max($g['custos']),
            ];
        }
        usort($itens, fn (array $a, array $b): int => strcmp(Str::lower($a['produto']), Str::lower($b['produto'])));

        return ['itens' => $itens, 'total' => count($itens)];
    }

    /**
     * Baixa FIFO: consome primeiro o lote que vence antes; lotes sem validade por último. Tudo ou nada.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function aplicarInjetavel(array $dados): array
    {
        $produto = $this->texto($dados, 'produto') ?? throw new AcaoRecusada('produto obrigatório');
        $pedido = $this->valor($dados, 'quantidade') ?? 0;
        if ($pedido <= 0) {
            throw new AcaoRecusada('quantidade deve ser maior que zero');
        }
        // Trava os movimentos do cliente: duas baixas ao mesmo tempo não consomem o mesmo saldo.
        EstoqueMovimento::query()->lockForUpdate()->get(['id']);

        $lotes = array_values(array_filter(
            $this->listarSaldoEstoque(['categoria' => $dados['categoria'] ?? null])['itens'],
            fn (array $s): bool => Str::lower($s['produto']) === Str::lower($produto) && $s['qtdAtual'] > 0,
        ));
        if ($lotes === []) {
            throw new AcaoRecusada('nenhum lote disponível de '.$produto);
        }
        usort($lotes, fn (array $a, array $b): int => match (true) {
            $a['validade'] === '' && $b['validade'] === '' => 0,
            $a['validade'] === '' => 1,
            $b['validade'] === '' => -1,
            default => strcmp($a['validade'], $b['validade']),
        });
        $disponivel = array_sum(array_column($lotes, 'qtdAtual'));
        if ($disponivel < $pedido) {
            throw new AcaoRecusada('estoque insuficiente de '.$produto.' (disponível '.self::numero($disponivel).', pedido '.self::numero($pedido).')');
        }

        $nome = $this->texto($dados, 'nomePaciente');
        $id = $this->texto($dados, 'idPaciente', 20);
        $ref = $id ?? ($nome !== null ? $this->codigoDaPaciente(null, $nome) : null);
        $obs = $nome !== null || $id !== null ? 'Aplicação em '.($nome ?? $id) : '';
        if (($extra = $this->texto($dados, 'observacao', 2000)) !== null) {
            $obs .= ($obs !== '' ? ' - ' : '').$extra;
        }
        $obs .= $ref !== null ? ' ('.$ref.')' : '';
        $origem = $this->texto($dados, 'origem', 40) ?? ($nome !== null || $id !== null ? 'aplicacao' : 'baixa');
        $data = $this->data($dados, 'data') ?? $this->hoje();

        $falta = $pedido;
        $baixados = [];
        foreach ($lotes as $lote) {
            if ($falta <= 0) {
                break;
            }
            $consumir = min($lote['qtdAtual'], $falta);
            $mov = EstoqueMovimento::query()->create([
                'tipo' => 'Saida',
                'produto' => $produto,
                'categoria' => $this->texto($dados, 'categoria', 20) ?? 'injetavel',
                'quantidade' => $consumir,
                'lote' => $lote['lote'] === '' ? null : $lote['lote'],
                'validade' => $lote['validade'] === '' ? null : $lote['validade'],
                'origem' => $origem,
                'data' => $data,
                'observacao' => $obs === '' ? null : $obs,
                'operador' => $this->operador(),
            ]);
            $baixados[] = ['lote' => $lote['lote'], 'validade' => $lote['validade'], 'quantidade' => $consumir, 'movimentoId' => $mov->public_id];
            $falta -= $consumir;
        }
        $this->audit->record('operacao.estoque.baixa', after: ['produto' => $produto, 'quantidade' => $pedido, 'lotes' => count($baixados)]);

        return ['ok' => true, 'baixados' => $baixados, 'totalBaixado' => $pedido];
    }

    /**
     * Badge do hub e cards da tela: vermelho = zerado ou vencido; amarelo = vence em até 60 dias ou abaixo do mínimo.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function alertasEstoque(array $dados): array
    {
        $saldo = $this->listarSaldoEstoque([])['itens'];
        $hoje = $this->hoje();
        $limite = Carbon::parse($hoje)->addDays(60)->format('Y-m-d');
        $vermelho = [];
        $amarelo = [];
        foreach ($saldo as $s) {
            $q = $s['qtdAtual'];
            $v = $s['validade'];
            if ($q <= 0 || ($v !== '' && $v <= $hoje)) {
                $vermelho[] = $s + ['motivo' => $q <= 0 ? 'zerado' : 'vencido'];
            } elseif (($v !== '' && $v <= $limite) || ($s['estoqueMinimo'] > 0 && $q < $s['estoqueMinimo'])) {
                $amarelo[] = $s + ['motivo' => $v !== '' && $v <= $limite ? 'vencendo' : 'abaixo_minimo'];
            }
        }

        return ['ok' => true, 'totalProdutos' => count($saldo), 'vermelho' => count($vermelho), 'amarelo' => count($amarelo), 'itensVermelho' => $vermelho, 'itensAmarelo' => $amarelo];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    private function lancar(array $dados, string $tipo): array
    {
        $produto = $this->texto($dados, 'produto') ?? throw new AcaoRecusada('produto obrigatório');
        $qtd = $this->valor($dados, 'quantidade') ?? 0;
        if ($qtd <= 0) {
            throw new AcaoRecusada('quantidade deve ser maior que zero');
        }
        $mov = EstoqueMovimento::query()->create([
            'tipo' => $tipo,
            'produto' => $produto,
            'categoria' => $this->categoria($dados, false),
            'quantidade' => $qtd,
            'lote' => $this->texto($dados, 'lote', 80),
            'validade' => $this->data($dados, 'validade'),
            'custo_unitario' => $this->valor($dados, 'custoUnitario'),
            'origem' => $this->texto($dados, 'origem', 40) ?? ($tipo === 'Entrada' ? 'compra' : 'ajuste'),
            'ref_id' => $this->texto($dados, 'refId', 60),
            'data' => $this->data($dados, 'data') ?? $this->hoje(),
            'observacao' => $this->texto($dados, 'observacao', 2000),
            'operador' => $this->operador(),
        ]);
        $this->audit->record($tipo === 'Entrada' ? 'operacao.estoque.entrada' : 'operacao.estoque.saida', $mov, after: ['produto' => $produto, 'quantidade' => $qtd]);

        return ['ok' => true, 'linha' => $mov->public_id];
    }

    /** @param array<string, mixed> $dados */
    private function produto(array $dados): EstoqueProduto
    {
        $linha = $this->texto($dados, 'linha', 26) ?? throw new AcaoRecusada('linha (id) obrigatório');

        return EstoqueProduto::query()->where('public_id', $linha)->first() ?? throw new AcaoRecusada('nenhuma linha atualizada (id não encontrado)');
    }

    /** @param array<string, mixed> $dados */
    private function categoria(array $dados, bool $obrigatoria): ?string
    {
        $c = $this->texto($dados, 'categoria', 20);
        $c = $c === null ? null : Str::lower($c);
        if ($c === null) {
            return null;
        }

        return in_array($c, EstoqueProduto::CATEGORIAS, true) ? $c : ($obrigatoria ? null : $c);
    }

    private function recusarRepetido(string $nome, string $categoria, ?int $exceto = null): void
    {
        $existe = EstoqueProduto::query()->where('ativo', true)->where('categoria', $categoria)->when($exceto !== null, fn ($q) => $q->whereKeyNot($exceto))
            ->get(['id', 'nome'])->contains(fn (EstoqueProduto $p): bool => Str::lower($p->nome) === Str::lower($nome));
        if ($existe) {
            throw new AcaoRecusada('já existe um produto "'.$nome.'" ativo nessa categoria');
        }
    }

    private static function numero(float $n): string
    {
        return rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
    }
}
