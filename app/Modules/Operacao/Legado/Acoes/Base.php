<?php

namespace App\Modules\Operacao\Legado\Acoes;

use App\Core\Audit\AuditLogger;
use App\Modules\Operacao\Legado\AcaoRecusada;
use App\Modules\Operacao\Models\Legado\Catalogo;
use App\Modules\Operacao\Models\Legado\CategoriaDespesa;
use App\Modules\Operacao\Models\Legado\Configuracao;
use App\Modules\Operacao\Models\Legado\SubcategoriaDespesa;

/**
 * Ações do hub e das Configurações (MC01). Mesmas entradas, saídas e mensagens do
 * operacao.js de produção; os dados ficam no MySQL, separados por cliente.
 */
final readonly class Base
{
    use Dados;

    public function __construct(private AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function listarServicos(array $dados): array
    {
        $tipo = $this->tipo($dados, 'parâmetro "tipo" obrigatório');
        $itens = Catalogo::query()->where('tipo', $tipo)->orderBy('nome')->pluck('nome')
            ->map(fn (string $n): string => trim($n))->filter()->values()->all();

        return ['itens' => $itens, 'tipo' => $tipo, 'fonte' => 'catalogos'];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function servicoAdicionarItem(array $dados): array
    {
        $tipo = $this->tipo($dados, 'tipo e item obrigatórios');
        $item = $this->texto($dados, 'item') ?? throw new AcaoRecusada('tipo e item obrigatórios');

        Catalogo::query()->firstOrCreate(['tipo' => $tipo, 'nome' => $item]);
        $this->audit->record('operacao.catalogo.adicionado', after: ['tipo' => $tipo, 'item' => $item]);

        return ['ok' => true, 'item' => $item, 'tipo' => $tipo];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function servicoRemoverItem(array $dados): array
    {
        $tipo = $this->tipo($dados, 'tipo e item obrigatórios');
        $item = $this->texto($dados, 'item') ?? throw new AcaoRecusada('tipo e item obrigatórios');

        $removidos = Catalogo::query()->where('tipo', $tipo)->where('nome', $item)->delete();
        $this->audit->record('operacao.catalogo.removido', after: ['tipo' => $tipo, 'item' => $item, 'removidos' => $removidos]);

        return ['ok' => true, 'removidos' => $removidos];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function servicoRenomearItem(array $dados): array
    {
        $tipo = $this->tipo($dados, 'tipo, antigo e novo obrigatórios');
        $antigo = $this->texto($dados, 'antigo');
        $novo = $this->texto($dados, 'novo');
        if ($antigo === null || $novo === null) {
            throw new AcaoRecusada('tipo, antigo e novo obrigatórios');
        }
        if ($antigo === $novo) {
            return ['ok' => true, 'atualizados' => 0];
        }
        if (Catalogo::query()->where('tipo', $tipo)->where('nome', $novo)->exists()) {
            throw new AcaoRecusada('Já existe um item com esse nome');
        }

        $atualizados = Catalogo::query()->where('tipo', $tipo)->where('nome', $antigo)->update(['nome' => $novo]);
        $this->audit->record('operacao.catalogo.renomeado', after: ['tipo' => $tipo, 'antigo' => $antigo, 'novo' => $novo]);

        return ['ok' => true, 'atualizados' => $atualizados];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function listarCatalogoDespesa(array $dados): array
    {
        $this->semearCatalogoDespesa();
        $categorias = CategoriaDespesa::query()->with(['subcategorias' => fn ($q) => $q->orderBy('ordem')->orderBy('nome')])
            ->orderBy('ordem')->orderBy('nome')->get();

        return ['categorias' => $categorias->map(fn (CategoriaDespesa $c): array => [
            'id' => $c->public_id,
            'nome' => $c->nome,
            'ordem' => $c->ordem,
            'naoOperacional' => $c->nao_operacional,
            'subcategorias' => $c->subcategorias->map(fn (SubcategoriaDespesa $s): array => ['id' => $s->public_id, 'nome' => $s->nome, 'ordem' => $s->ordem])->all(),
        ])->all()];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function cadastrarCategoriaDespesa(array $dados): array
    {
        $nome = $this->texto($dados, 'nome') ?? throw new AcaoRecusada('nome obrigatório');
        $categoria = CategoriaDespesa::query()->create(['nome' => $nome, 'ordem' => $this->inteiro($dados, 'ordem')]);
        $this->audit->record('operacao.categoria_despesa.cadastrada', $categoria, after: ['nome' => $nome]);

        return ['ok' => true, 'id' => $categoria->public_id, 'nome' => $nome];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function atualizarCategoriaDespesa(array $dados): array
    {
        $categoria = $this->categoria($dados, 'id');
        $mudancas = $this->mudancas($dados);
        $categoria->update($mudancas);
        $this->audit->record('operacao.categoria_despesa.atualizada', $categoria, after: $mudancas);

        return ['ok' => true];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function removerCategoriaDespesa(array $dados): array
    {
        // As subcategorias saem junto (FK em cascata). Lançamentos antigos guardam só o texto.
        $categoria = CategoriaDespesa::query()->where('public_id', $this->id($dados, 'id'))->first();
        if ($categoria !== null) {
            $categoria->subcategorias()->delete();
            $categoria->delete();
            $this->audit->record('operacao.categoria_despesa.removida', $categoria);
        }

        return ['ok' => true];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function cadastrarSubcategoriaDespesa(array $dados): array
    {
        $categoria = $this->categoria($dados, 'categoriaId');
        $nome = $this->texto($dados, 'nome') ?? throw new AcaoRecusada('nome obrigatório');
        $sub = SubcategoriaDespesa::query()->create(['categoria_id' => $categoria->id, 'nome' => $nome, 'ordem' => $this->inteiro($dados, 'ordem')]);
        $this->audit->record('operacao.subcategoria_despesa.cadastrada', $sub, after: ['nome' => $nome]);

        return ['ok' => true, 'id' => $sub->public_id, 'nome' => $nome];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function atualizarSubcategoriaDespesa(array $dados): array
    {
        $sub = SubcategoriaDespesa::query()->where('public_id', $this->id($dados, 'id'))->first()
            ?? throw new AcaoRecusada('nenhuma linha atualizada (id não encontrado)');
        $mudancas = $this->mudancas($dados);
        $sub->update($mudancas);
        $this->audit->record('operacao.subcategoria_despesa.atualizada', $sub, after: $mudancas);

        return ['ok' => true];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function removerSubcategoriaDespesa(array $dados): array
    {
        $sub = SubcategoriaDespesa::query()->where('public_id', $this->id($dados, 'id'))->first();
        if ($sub !== null) {
            $sub->delete();
            $this->audit->record('operacao.subcategoria_despesa.removida', $sub);
        }

        return ['ok' => true];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function getConfig(array $dados): array
    {
        return Configuracao::todas();
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function setConfig(array $dados): array
    {
        $chave = $this->texto($dados, 'chave') ?? throw new AcaoRecusada('chave obrigatória');
        if (! in_array($chave, Configuracao::CHAVES, true)) {
            throw new AcaoRecusada('Configuração desconhecida: '.$chave);
        }
        $valor = isset($dados['valor']) && is_scalar($dados['valor']) ? mb_substr((string) $dados['valor'], 0, 5000) : null;

        Configuracao::query()->updateOrCreate(['chave' => $chave], ['valor' => $valor]);
        $this->audit->record('operacao.configuracao.alterada', after: ['chave' => $chave]);

        return ['ok' => true, 'chave' => $chave, 'valor' => $valor];
    }

    /** Categorias não operacionais (não contam no "Total gasto"), como no legado. */
    private const NAO_OPERACIONAIS = ['Sócios e distribuição de lucros'];

    /**
     * Cliente sem nenhuma categoria recebe o catálogo inicial do legado, de uma vez.
     * (O legado fazia isso pelo navegador, com uma chamada por categoria e subcategoria.)
     */
    private function semearCatalogoDespesa(): void
    {
        if (CategoriaDespesa::query()->exists()) {
            return;
        }

        /** @var array<string, list<string>> $catalogo */
        $catalogo = require dirname(__DIR__).'/Dados/catalogo-despesas.php';
        $ordem = 0;
        foreach ($catalogo as $nome => $subs) {
            $categoria = CategoriaDespesa::query()->create(['nome' => $nome, 'ordem' => $ordem++, 'nao_operacional' => in_array($nome, self::NAO_OPERACIONAIS, true)]);
            foreach ($subs as $i => $sub) {
                SubcategoriaDespesa::query()->create(['categoria_id' => $categoria->id, 'nome' => $sub, 'ordem' => $i]);
            }
        }
        $this->audit->record('operacao.categoria_despesa.semeadas', after: ['categorias' => count($catalogo)]);
    }

    /** @param array<string, mixed> $dados */
    private function categoria(array $dados, string $campo): CategoriaDespesa
    {
        return CategoriaDespesa::query()->where('public_id', $this->id($dados, $campo))->first()
            ?? throw new AcaoRecusada('nenhuma linha atualizada (id não encontrado)');
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    private function mudancas(array $dados): array
    {
        $mudancas = [];
        if (array_key_exists('nome', $dados)) {
            $mudancas['nome'] = $this->texto($dados, 'nome') ?? throw new AcaoRecusada('nome obrigatório');
        }
        if (array_key_exists('ordem', $dados)) {
            $mudancas['ordem'] = $this->inteiro($dados, 'ordem');
        }

        return $mudancas;
    }
}
