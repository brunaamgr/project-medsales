<?php

namespace App\Modules\Operacao\Pinhabel\Legado\Acoes;

use App\Core\Audit\AuditLogger;
use App\Modules\Operacao\Pinhabel\Legado\AcaoRecusada;
use App\Modules\Operacao\Pinhabel\Models\AplicacaoInjetavel;
use App\Modules\Operacao\Pinhabel\Models\InjetavelLote;
use App\Modules\Operacao\Pinhabel\Models\InjetavelMovimento;
use App\Modules\Operacao\Pinhabel\Models\InjetavelProduto;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Injetáveis da Pinhabel (PB06), como o lib/mounjaro.mjs da ponte dela: estoque por lote em mg,
 * saída nunca maior que o disponível, FIFO pelo lote que vence primeiro, movimentos com sinal
 * e tudo na auditoria. Cada ação roda numa transação só (Despachante); a baixa trava os lotes.
 */
final readonly class Injetaveis
{
    use Dados, Registros;

    /** Tipos de movimento avulso da tela do estoque. */
    private const TIPOS_MOVIMENTO = ['Venda', 'Perda', 'Descarte', 'Ajuste', 'Transferência'];

    public function __construct(private AuditLogger $audit) {}

    // ── Produtos ────────────────────────────────────────────────────────────

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function cadastrarProdutoMounjaro(array $dados): array
    {
        $nome = $this->texto($dados, 'nome') ?? throw new AcaoRecusada('nome obrigatório');
        $existe = InjetavelProduto::query()->get()->contains(fn (InjetavelProduto $p): bool => self::norm($p->nome) === self::norm($nome));
        if ($existe) {
            throw new AcaoRecusada('produto já existe');
        }

        $produto = InjetavelProduto::query()->create([
            'codigo' => $this->proximoCodigo(InjetavelProduto::class, 'MJ'),
            'nome' => $nome,
            'unidade_medida' => $this->texto($dados, 'unidade_medida', 20) ?? $this->texto($dados, 'concentracao', 20) ?? 'mg',
            'fabricante' => $this->texto($dados, 'fabricante'),
            'unidade' => $this->texto($dados, 'unidade', 20) ?? 'un',
            'estoque_minimo' => $this->mg($dados['estoque_minimo'] ?? null),
            'status' => $this->texto($dados, 'status', 20) ?? 'Ativo',
        ]);
        $this->audit->record('operacao_pinhabel.injetaveis.produto_criado', $produto, after: $produto->only(['codigo', 'nome', 'unidade_medida', 'status']));

        return ['ok' => true, 'codigo' => $produto->codigo, 'id' => $produto->public_id];
    }

    /**
     * Produtos com o disponível dos lotes não vencidos e o valor em estoque.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function listarProdutosMounjaro(array $dados): array
    {
        $lotes = InjetavelLote::query()->get()->groupBy('produto_id');
        $itens = InjetavelProduto::query()->orderBy('nome')->get()->map(function (InjetavelProduto $p) use ($lotes): array {
            /** @var Collection<int, InjetavelLote> $validos */
            $validos = ($lotes->get($p->id) ?? collect())->filter(fn (InjetavelLote $l): bool => $this->situacao($l) !== 'Vencido');
            $disponivel = round((float) $validos->sum(fn (InjetavelLote $l): float => (float) $l->quantidade_disponivel), 3);
            $minimo = (float) $p->estoque_minimo;

            return [
                'id' => $p->public_id,
                'codigo' => $p->codigo,
                'nome' => $p->nome,
                'apresentacao' => '',
                'unidade_medida' => $p->unidade_medida,
                'unidade' => $p->unidade,
                'estoque_minimo' => $minimo,
                'status' => $p->status,
                'disponivel' => $disponivel,
                'valor_em_estoque' => round((float) $validos->sum(fn (InjetavelLote $l): float => (float) $l->quantidade_disponivel * (float) $l->valor_unitario), 2),
                'abaixo_minimo' => $minimo > 0 && $disponivel <= $minimo,
            ];
        })->all();

        return ['ok' => true, 'itens' => $itens];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function atualizarProdutoMounjaro(array $dados): array
    {
        $produto = $this->produto($dados['id'] ?? null) ?? throw new AcaoRecusada('produto não encontrado');

        $patch = [];
        foreach (['nome', 'fabricante', 'unidade', 'status'] as $campo) {
            if (array_key_exists($campo, $dados)) {
                $patch[$campo] = $this->texto($dados, $campo) ?? '';
            }
        }
        if (array_key_exists('unidade_medida', $dados) || array_key_exists('concentracao', $dados)) {
            $patch['unidade_medida'] = $this->texto($dados, array_key_exists('unidade_medida', $dados) ? 'unidade_medida' : 'concentracao', 20) ?? '';
        }
        if (array_key_exists('estoque_minimo', $dados)) {
            $patch['estoque_minimo'] = $this->mg($dados['estoque_minimo']);
        }
        if (($patch['nome'] ?? null) === '') {
            throw new AcaoRecusada('nome obrigatório');
        }
        if ($patch === []) {
            return ['ok' => true, 'alterou' => 0];
        }

        $antes = $produto->only(array_keys($patch));
        $produto->update($patch);
        $this->audit->record('operacao_pinhabel.injetaveis.produto_editado', $produto, before: $antes, after: $patch);

        return ['ok' => true, 'alterou' => count($patch)];
    }

    /**
     * Só sai produto sem lote (e sem movimento solto); produto em uso fica Inativo.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function excluirProdutoMounjaro(array $dados): array
    {
        $produto = $this->produto($dados['id'] ?? null) ?? throw new AcaoRecusada('produto não encontrado');
        $lotes = InjetavelLote::query()->where('produto_id', $produto->id)->count();
        if ($lotes > 0) {
            throw new AcaoRecusada('Este produto tem '.$lotes.' lote(s) cadastrado(s). Remova os lotes/estoque antes, ou use o status Inativo.');
        }
        if (InjetavelMovimento::query()->where('produto_id', $produto->id)->exists()) {
            throw new AcaoRecusada('Este produto tem movimentos registrados. Use o status Inativo.');
        }

        $this->audit->record('operacao_pinhabel.injetaveis.produto_excluido', $produto, before: $produto->only(['codigo', 'nome', 'unidade_medida', 'status']));
        $produto->delete();

        return ['ok' => true, 'excluido' => true];
    }

    // ── Lotes ───────────────────────────────────────────────────────────────

    /**
     * Entrada de estoque: um lote novo (LT) e o movimento de Entrada.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function registrarEntradaLote(array $dados): array
    {
        if ($this->texto($dados, 'produto_id', 40) === null) {
            throw new AcaoRecusada('produto_id obrigatório');
        }
        $qtd = $this->mg($dados['quantidade'] ?? null);
        if ($qtd <= 0) {
            throw new AcaoRecusada('quantidade deve ser > 0');
        }
        $validade = $this->data($dados['data_validade'] ?? null) ?? throw new AcaoRecusada('data de validade obrigatória');
        $produto = $this->produto($dados['produto_id']) ?? throw new AcaoRecusada('produto não encontrado');

        $valorUnit = $this->numeroBR($dados['valor_unitario'] ?? null, 6);
        $valorTotal = array_key_exists('valor_total', $dados) ? $this->numeroBR($dados['valor_total']) : round($valorUnit * $qtd, 2);
        $entrada = $this->data($dados['data_entrada'] ?? null) ?? self::hoje();

        $lote = InjetavelLote::query()->create([
            'codigo' => $this->proximoCodigo(InjetavelLote::class, 'LT'),
            'produto_id' => $produto->id,
            'numero_lote' => $this->texto($dados, 'numero_lote', 60) ?? '',
            'dose' => $this->texto($dados, 'dose', 40),
            'data_fabricacao' => $this->data($dados['data_fabricacao'] ?? null),
            'data_validade' => $validade,
            'quantidade_inicial' => $qtd,
            'quantidade_disponivel' => $qtd,
            'valor_unitario' => $valorUnit > 0 ? $valorUnit : null,
            'valor_total' => $valorTotal > 0 ? $valorTotal : null,
            'data_entrada' => $entrada,
            'fornecedor' => $this->texto($dados, 'fornecedor'),
            'numero_nf' => $this->texto($dados, 'numero_nf', 60),
            'local_armazenamento' => $this->texto($dados, 'local_armazenamento'),
            'responsavel' => $this->operador() ?? $this->texto($dados, 'responsavel'),
            'observacoes' => $this->texto($dados, 'observacoes', 2000),
            'situacao' => $validade < self::hoje() ? 'Vencido' : 'Disponível',
        ]);
        $this->movimento([
            'tipo' => 'Entrada', 'produto_id' => $produto->id, 'lote_id' => $lote->id, 'quantidade' => $qtd,
            'data' => $entrada, 'responsavel' => $lote->responsavel, 'observacoes' => $lote->observacoes,
        ]);
        $this->audit->record('operacao_pinhabel.injetaveis.lote_criado', $lote, after: $this->resumoLote($lote));

        return ['ok' => true, 'codigo' => $lote->codigo, 'id' => $lote->public_id];
    }

    /**
     * Lotes por validade, com situação e alerta de vencimento (30, 60, 90 dias).
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function listarLotesMounjaro(array $dados): array
    {
        $produtos = InjetavelProduto::query()->get()->keyBy('id');
        $hoje = self::hoje();
        $em = fn (int $dias): string => Carbon::parse($hoje)->addDays($dias)->toDateString();
        [$em30, $em60, $em90] = [$em(30), $em(60), $em(90)];

        $itens = InjetavelLote::query()->orderBy('data_validade')->orderBy('id')->get()->map(function (InjetavelLote $l) use ($produtos, $hoje, $em30, $em60, $em90): array {
            $validade = $l->data_validade->toDateString();
            $disp = (float) $l->quantidade_disponivel;
            $alerta = match (true) {
                $validade < $hoje => 'Vencido',
                $validade <= $em30 => 'Vence em 30 dias',
                $validade <= $em60 => 'Vence em 60 dias',
                $validade <= $em90 => 'Vence em 90 dias',
                default => '',
            };
            $produto = $produtos->get($l->produto_id);

            return [
                'id' => $l->public_id,
                'codigo' => $l->codigo,
                'produto_id' => (string) $produto?->public_id,
                'produto' => (string) $produto?->nome,
                'dose' => (string) $l->dose,
                'numero_lote' => $l->numero_lote,
                'data_fabricacao' => $l->data_fabricacao?->toDateString() ?? '',
                'data_validade' => $validade,
                'quantidade_inicial' => (float) $l->quantidade_inicial,
                'quantidade_disponivel' => $disp,
                'quantidade_usada' => round((float) $l->quantidade_inicial - $disp, 3),
                'valor_unitario' => (float) $l->valor_unitario,
                'valor_total' => (float) $l->valor_total,
                'data_entrada' => $l->data_entrada->toDateString(),
                'fornecedor' => (string) $l->fornecedor,
                'numero_nf' => (string) $l->numero_nf,
                'local_armazenamento' => (string) $l->local_armazenamento,
                'responsavel' => (string) $l->responsavel,
                'observacoes' => (string) $l->observacoes,
                'situacao' => $this->situacao($l),
                'alerta' => $alerta,
            ];
        });

        $produtoId = $this->texto($dados, 'produto_id', 40);
        $situacao = $this->texto($dados, 'situacao', 20);

        return ['ok' => true, 'itens' => $itens
            ->filter(fn (array $it): bool => ($produtoId === null || $it['produto_id'] === $produtoId) && ($situacao === null || $it['situacao'] === $situacao))
            ->values()->all()];
    }

    /**
     * Edita os dados do lote e recalcula a situação (e o valor total, se mudou quantidade ou preço).
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function atualizarLoteMounjaro(array $dados): array
    {
        $lote = $this->lote($dados['id'] ?? null) ?? throw new AcaoRecusada('lote não encontrado');

        $patch = [];
        foreach (['numero_lote' => 60, 'dose' => 40, 'fornecedor' => 255, 'numero_nf' => 60, 'observacoes' => 2000] as $campo => $max) {
            if (array_key_exists($campo, $dados)) {
                $patch[$campo] = $this->texto($dados, $campo, $max) ?? ($campo === 'numero_lote' ? '' : null);
            }
        }
        if (array_key_exists('data_validade', $dados)) {
            $patch['data_validade'] = $this->data($dados['data_validade']) ?? throw new AcaoRecusada('data de validade obrigatória');
        }
        if (array_key_exists('data_fabricacao', $dados)) {
            $patch['data_fabricacao'] = $this->data($dados['data_fabricacao']);
        }
        if (array_key_exists('valor_unitario', $dados)) {
            $patch['valor_unitario'] = $this->numeroBR($dados['valor_unitario'], 6) ?: null;
        }
        foreach (['quantidade_inicial', 'quantidade_disponivel'] as $campo) {
            if (array_key_exists($campo, $dados)) {
                $patch[$campo] = $this->mg($dados[$campo]);
            }
        }
        if ($patch === []) {
            return ['ok' => true, 'alterou' => 0];
        }
        if (array_key_exists('quantidade_inicial', $patch) || array_key_exists('valor_unitario', $patch)) {
            $inicial = (float) ($patch['quantidade_inicial'] ?? $lote->quantidade_inicial);
            $unitario = (float) ($patch['valor_unitario'] ?? $lote->valor_unitario);
            $patch['valor_total'] = round($unitario * $inicial, 2) ?: null;
        }

        $antes = $this->resumoLote($lote);
        $lote->fill($patch);
        $lote->situacao = $this->situacao($lote);
        $lote->save();
        $this->audit->record('operacao_pinhabel.injetaveis.lote_editado', $lote, before: $antes, after: $this->resumoLote($lote));

        return ['ok' => true];
    }

    /**
     * Exclui o lote e os movimentos dele; o histórico inteiro fica na auditoria antes.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function excluirLoteMounjaro(array $dados): array
    {
        $lote = $this->lote($dados['id'] ?? null) ?? throw new AcaoRecusada('lote não encontrado');
        $movimentos = InjetavelMovimento::query()->where('lote_id', $lote->id)->orderBy('id')->get();

        $this->audit->record('operacao_pinhabel.injetaveis.lote_excluido', $lote, before: $this->resumoLote($lote) + [
            'movimentos' => $movimentos->map(fn (InjetavelMovimento $m): array => [
                'tipo' => $m->tipo, 'quantidade' => (float) $m->quantidade, 'data' => $m->data->toDateString(),
                'paciente' => $m->paciente, 'responsavel' => $m->responsavel, 'observacoes' => $m->observacoes,
            ])->all(),
        ]);
        InjetavelMovimento::query()->where('lote_id', $lote->id)->delete();
        $lote->delete();

        return ['ok' => true, 'excluido' => true, 'movimentos_arquivados' => $movimentos->count()];
    }

    // ── Aplicação, venda e movimentos ───────────────────────────────────────

    /**
     * Aplicação em paciente: o lote escolhido ou FIFO; também vai para o Painel Central.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function aplicarMounjaro(array $dados): array
    {
        $paciente = $this->texto($dados, 'paciente') ?? throw new AcaoRecusada('paciente obrigatório');
        if ($this->texto($dados, 'produto_id', 40) === null) {
            throw new AcaoRecusada('produto_id obrigatório');
        }
        $produto = $this->produto($dados['produto_id']) ?? throw new AcaoRecusada('produto não encontrado');
        $data = $this->data($dados['data'] ?? null) ?? self::hoje();

        $baixa = $this->baixar($produto, $this->texto($dados, 'lote_id', 40), $this->mg($dados['quantidade'] ?? null), 'Aplicação', [
            'paciente' => $paciente,
            'medico' => $this->texto($dados, 'medico'),
            'dosagem' => $this->texto($dados, 'dosagem', 60),
            'data' => $data,
            'observacoes' => $this->texto($dados, 'observacoes', 2000),
        ]);

        $usados = $baixa['lotes_usados'];
        $aplicacao = AplicacaoInjetavel::query()->create([
            'data' => $data,
            'paciente' => $paciente,
            'quantidade' => str_replace('.', ',', self::fmt($baixa['quantidade'])).' mg',
            'lote' => implode(', ', array_filter(array_column($usados, 'numero_lote'))) ?: null,
            'origem_estoque' => 'injetaveis',
            'lote_baixas' => array_map(fn (array $u): array => ['lote_id' => $u['lote_id'], 'qtd' => $u['usado']], $usados),
        ]);
        $this->audit->record('operacao_pinhabel.injetaveis.aplicacao', $aplicacao, after: [
            'produto' => $produto->codigo, 'quantidade' => $baixa['quantidade'], 'lotes' => array_column($usados, 'lote'),
        ]);

        return $baixa;
    }

    /**
     * Venda de caneta inteira, do lote escolhido: unidades × conteúdo do frasco (dose) em mg,
     * e uma entrada no caixa por forma de pagamento.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function vendaInjetavel(array $dados): array
    {
        $paciente = $this->texto($dados, 'paciente') ?? throw new AcaoRecusada('paciente obrigatório');
        if ($this->texto($dados, 'produto_id', 40) === null) {
            throw new AcaoRecusada('produto obrigatório');
        }
        $loteId = $this->texto($dados, 'lote_id', 40) ?? throw new AcaoRecusada('escolha de qual lote a venda sai');
        $canetas = (int) round($this->numeroBR($dados['canetas'] ?? null));
        if ($canetas <= 0) {
            throw new AcaoRecusada('informe quantas unidades (canetas) vender');
        }
        $produto = $this->produto($dados['produto_id']) ?? throw new AcaoRecusada('produto não encontrado');
        $lote = $this->lote($loteId) ?? throw new AcaoRecusada('lote não encontrado');

        $mgPorCaneta = (float) preg_replace('/[^\d.]/', '', str_replace(',', '.', (string) $lote->dose));
        if ($mgPorCaneta <= 0) {
            throw new AcaoRecusada('esse lote não tem o conteúdo por frasco (mg) definido — não dá pra vender por unidade');
        }
        $mg = round($canetas * $mgPorCaneta, 3);
        $disp = (float) $lote->quantidade_disponivel;
        if ($mg > $disp + 1e-6) {
            throw new AcaoRecusada('estoque insuficiente nesse lote: dá pra '.((int) floor($disp / $mgPorCaneta)).' unidade(s) ('.self::fmt($disp).' mg)');
        }

        $data = $this->data($dados['data'] ?? null) ?? self::hoje();
        $this->baixar($produto, $loteId, $mg, 'Venda', ['paciente' => $paciente, 'data' => $data, 'observacoes' => $this->texto($dados, 'observacoes', 2000)]);
        $resultado = ['ok' => true, 'canetas' => $canetas, 'mg' => $mg, 'numero_lote' => $lote->numero_lote];

        $valor = $this->numeroBR($dados['valor'] ?? null);
        if ($valor > 0) {
            $pagamentos = $this->pagamentos($dados, $valor, '');
            foreach ($pagamentos as $p) {
                $this->lancarEntrada([
                    'id_paciente' => null, 'id_referencia' => null, 'data' => $data, 'paciente' => $paciente, 'origem' => null,
                    'forma' => $p['forma'], 'parcelas' => $p['parcelas'], 'valor' => $p['valor'],
                    'tipo' => 'Produto', 'tipo_lancamento' => 'Venda injetável',
                ]);
            }
            $resultado['receita_entradas'] = count($pagamentos);
        }
        $this->audit->record('operacao_pinhabel.injetaveis.venda', $lote, after: ['canetas' => $canetas, 'mg' => $mg, 'valor' => $valor]);

        return $resultado;
    }

    /**
     * Perda, Descarte e Venda baixam por FIFO; Ajuste e Transferência são lançamento direto
     * (Ajuste com lote corrige o disponível dele).
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function registrarMovimentoMounjaro(array $dados): array
    {
        $tipo = $this->texto($dados, 'tipo', 20) ?? '';
        if (! in_array($tipo, self::TIPOS_MOVIMENTO, true)) {
            throw new AcaoRecusada('tipo inválido (use: '.implode(', ', self::TIPOS_MOVIMENTO).')');
        }
        $produtoId = $this->texto($dados, 'produto_id', 40);
        $produto = $produtoId === null ? null : ($this->produto($produtoId) ?? throw new AcaoRecusada('produto não encontrado'));
        $loteId = $this->texto($dados, 'lote_id', 40);
        $data = $this->data($dados['data'] ?? null) ?? self::hoje();

        if ($tipo === 'Ajuste' || $tipo === 'Transferência') {
            $lote = $loteId === null ? null : ($this->lote($loteId, true) ?? throw new AcaoRecusada('lote não encontrado'));
            $qtd = $this->mg($dados['quantidade'] ?? null);
            $mov = $this->movimento([
                'tipo' => $tipo, 'produto_id' => $produto->id ?? $lote?->produto_id, 'lote_id' => $lote?->id, 'quantidade' => $qtd, 'data' => $data,
                'responsavel' => $this->operador() ?? $this->texto($dados, 'responsavel'),
                'local_origem' => $this->texto($dados, 'local_origem'), 'local_destino' => $this->texto($dados, 'local_destino'),
                'observacoes' => $this->texto($dados, 'observacoes', 2000),
            ]);
            if ($tipo === 'Ajuste' && $lote !== null) {
                $novo = round((float) $lote->quantidade_disponivel + $qtd, 3);
                $lote->quantidade_disponivel = (string) max(0, $novo);
                $lote->situacao = $novo <= 0 ? 'Esgotado' : ($lote->data_validade->toDateString() < self::hoje() ? 'Vencido' : 'Disponível');
                $lote->save();
            }
            $this->audit->record('operacao_pinhabel.injetaveis.movimento', $mov, after: ['tipo' => $tipo, 'quantidade' => $qtd, 'lote' => $lote?->codigo]);

            return ['ok' => true, 'tipo' => $tipo];
        }

        if ($produto === null) {
            throw new AcaoRecusada('produto_id obrigatório');
        }

        return $this->baixar($produto, $loteId, $this->mg($dados['quantidade'] ?? null), $tipo, [
            'paciente' => $this->texto($dados, 'paciente'), 'data' => $data, 'observacoes' => $this->texto($dados, 'observacoes', 2000),
        ]);
    }

    /**
     * Movimentos (todos ou de um lote), mais recentes primeiro; filtros tipo e mês (AAAA-MM).
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function listarMovimentosMounjaroLote(array $dados): array
    {
        $consulta = InjetavelMovimento::query()->orderByDesc('data')->orderByDesc('id');
        $loteId = $this->texto($dados, 'lote_id', 40);
        if ($loteId !== null) {
            $consulta->where('lote_id', $this->lote($loteId)->id ?? 0);
        }
        $produtos = InjetavelProduto::query()->get()->keyBy('id');
        $lotes = InjetavelLote::query()->get()->keyBy('id');
        $tipo = $this->texto($dados, 'tipo', 20);
        $mes = $this->texto($dados, 'mes', 7);

        $itens = $consulta->get()
            ->filter(fn (InjetavelMovimento $m): bool => ($tipo === null || $m->tipo === $tipo) && ($mes === null || str_starts_with($m->data->toDateString(), $mes)))
            ->map(function (InjetavelMovimento $m) use ($produtos, $lotes): array {
                $lote = $lotes->get($m->lote_id ?? 0);

                return [
                    'id' => $m->public_id,
                    'tipo' => $m->tipo,
                    'produto' => (string) $produtos->get($m->produto_id ?? 0)?->nome,
                    'lote' => $lote->codigo ?? '—',
                    'numero_lote' => (string) $lote?->numero_lote,
                    'dose' => (string) $lote?->dose,
                    'quantidade' => (float) $m->quantidade,
                    'data' => $m->data->toDateString(),
                    'paciente' => (string) $m->paciente,
                    'medico' => (string) $m->medico,
                    'dosagem' => (string) $m->dosagem,
                    'responsavel' => (string) $m->responsavel,
                    'observacoes' => (string) $m->observacoes,
                ];
            })->values()->all();

        return ['ok' => true, 'itens' => $itens];
    }

    /**
     * Só data, paciente e observação: quantidade, tipo e lote não mudam (excluir e refazer).
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function atualizarMovimentoMounjaro(array $dados): array
    {
        $mov = $this->movimentoPorId($dados['id'] ?? null);

        $patch = [];
        if (array_key_exists('data', $dados)) {
            $patch['data'] = $this->data($dados['data']) ?? throw new AcaoRecusada('data obrigatória');
        }
        if (array_key_exists('paciente', $dados)) {
            $patch['paciente'] = $this->texto($dados, 'paciente');
        }
        if (array_key_exists('observacoes', $dados)) {
            $patch['observacoes'] = $this->texto($dados, 'observacoes', 2000);
        }
        if ($patch === []) {
            return ['ok' => true, 'alterou' => 0];
        }

        $antes = ['data' => $mov->data->toDateString(), 'paciente' => $mov->paciente, 'observacoes' => $mov->observacoes];
        $mov->update($patch);
        $this->audit->record('operacao_pinhabel.injetaveis.movimento_editado', $mov, before: array_intersect_key($antes, $patch), after: $patch);

        return ['ok' => true];
    }

    /**
     * Desfaz o efeito no lote (saída volta, entrada sai) e apaga o movimento.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function excluirMovimentoMounjaro(array $dados): array
    {
        $mov = $this->movimentoPorId($dados['id'] ?? null);
        if ($mov->lote_id !== null) {
            $lote = InjetavelLote::query()->whereKey($mov->lote_id)->lockForUpdate()->first();
            if ($lote !== null) {
                $lote->quantidade_disponivel = (string) round((float) $lote->quantidade_disponivel - (float) $mov->quantidade, 3);
                $lote->situacao = $this->situacao($lote);
                $lote->save();
            }
        }

        $this->audit->record('operacao_pinhabel.injetaveis.movimento_excluido', $mov, before: [
            'tipo' => $mov->tipo, 'quantidade' => (float) $mov->quantidade, 'data' => $mov->data->toDateString(), 'paciente' => $mov->paciente,
        ]);
        $mov->delete();

        return ['ok' => true, 'excluido' => true];
    }

    // ── Apoio ───────────────────────────────────────────────────────────────

    /**
     * Baixa por FIFO (ou só no lote informado). Saída nunca maior que o disponível.
     *
     * @param  array{paciente?: string|null, medico?: string|null, dosagem?: string|null, data: string, observacoes?: string|null}  $extra
     * @return array{ok: true, tipo: string, quantidade: float, lotes_usados: list<array{lote_id: string, lote: string, numero_lote: string, dose: string, usado: float}>}
     */
    private function baixar(InjetavelProduto $produto, ?string $loteForcado, float $qtd, string $tipo, array $extra): array
    {
        if ($qtd <= 0) {
            throw new AcaoRecusada('quantidade deve ser > 0');
        }

        if ($loteForcado !== null) {
            $candidatos = collect([$this->lote($loteForcado, true) ?? throw new AcaoRecusada('lote não encontrado')]);
        } else {
            $hoje = self::hoje();
            $candidatos = InjetavelLote::query()->where('produto_id', $produto->id)->where('situacao', 'Disponível')
                ->orderBy('data_validade')->orderBy('id')->lockForUpdate()->get()
                ->filter(fn (InjetavelLote $l): bool => (float) $l->quantidade_disponivel > 0 && $l->data_validade->toDateString() >= $hoje)
                ->values();
        }

        $total = round((float) $candidatos->sum(fn (InjetavelLote $l): float => (float) $l->quantidade_disponivel), 3);
        if ($total < $qtd) {
            throw new AcaoRecusada('estoque insuficiente: disponível '.self::fmt($total).', solicitado '.self::fmt($qtd));
        }

        $restante = $qtd;
        $usados = [];
        foreach ($candidatos as $lote) {
            $disp = (float) $lote->quantidade_disponivel;
            if ($restante <= 0 || $disp <= 0) {
                continue;
            }
            $usar = round(min($disp, $restante), 3);
            $restante = round($restante - $usar, 3);
            $novo = round($disp - $usar, 3);
            $lote->quantidade_disponivel = (string) $novo;
            $lote->situacao = $novo <= 0 ? 'Esgotado' : ($lote->data_validade->toDateString() < self::hoje() ? 'Vencido' : 'Disponível');
            $lote->save();

            $this->movimento([
                'tipo' => $tipo, 'produto_id' => $lote->produto_id, 'lote_id' => $lote->id, 'quantidade' => -$usar, 'data' => $extra['data'],
                'paciente' => $extra['paciente'] ?? null, 'medico' => $extra['medico'] ?? null, 'dosagem' => $extra['dosagem'] ?? null,
                'responsavel' => $this->operador(), 'observacoes' => $extra['observacoes'] ?? null,
            ]);
            $usados[] = ['lote_id' => $lote->public_id, 'lote' => $lote->codigo, 'numero_lote' => $lote->numero_lote, 'dose' => (string) $lote->dose, 'usado' => $usar];
        }

        return ['ok' => true, 'tipo' => $tipo, 'quantidade' => $qtd, 'lotes_usados' => $usados];
    }

    /** @param array<string, mixed> $campos */
    private function movimento(array $campos): InjetavelMovimento
    {
        return InjetavelMovimento::query()->create(['chave' => $this->novaChave(InjetavelMovimento::class)] + $campos);
    }

    /** Situação efetiva: vencido pela validade, esgotado sem saldo, senão disponível. */
    private function situacao(InjetavelLote $lote): string
    {
        return match (true) {
            $lote->data_validade->toDateString() < self::hoje() => 'Vencido',
            (float) $lote->quantidade_disponivel <= 0 => 'Esgotado',
            default => 'Disponível',
        };
    }

    /** @return array<string, mixed> */
    private function resumoLote(InjetavelLote $lote): array
    {
        return [
            'codigo' => $lote->codigo, 'numero_lote' => $lote->numero_lote, 'dose' => $lote->dose,
            'data_validade' => $lote->data_validade->toDateString(), 'quantidade_inicial' => (float) $lote->quantidade_inicial,
            'quantidade_disponivel' => (float) $lote->quantidade_disponivel, 'valor_unitario' => (float) $lote->valor_unitario,
            'situacao' => $lote->situacao,
        ];
    }

    private function produto(mixed $id): ?InjetavelProduto
    {
        return is_string($id) && $id !== '' ? InjetavelProduto::query()->where('public_id', $id)->first() : null;
    }

    private function lote(mixed $id, bool $travar = false): ?InjetavelLote
    {
        if (! is_string($id) || $id === '') {
            return null;
        }
        $consulta = InjetavelLote::query()->where('public_id', $id);

        return ($travar ? $consulta->lockForUpdate() : $consulta)->first();
    }

    private function movimentoPorId(mixed $id): InjetavelMovimento
    {
        if (! is_string($id) || trim($id) === '') {
            throw new AcaoRecusada('id obrigatório');
        }

        return InjetavelMovimento::query()->where('public_id', trim($id))->first() ?? throw new AcaoRecusada('movimento não encontrado');
    }

    /** Quantidade em mg (até 3 casas). */
    private function mg(mixed $valor): float
    {
        return $this->numeroBR($valor, 3);
    }

    /** Número como o JavaScript mostra: 10, 2.5 (sem zeros sobrando). */
    private static function fmt(float $n): string
    {
        return rtrim(rtrim(number_format($n, 3, '.', ''), '0'), '.');
    }
}
