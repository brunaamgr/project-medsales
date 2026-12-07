<?php

namespace App\Modules\Operacao\Pinhabel\Legado\Acoes;

use App\Core\Audit\AuditLogger;
use App\Modules\Operacao\Pinhabel\Legado\AcaoRecusada;
use App\Modules\Operacao\Pinhabel\Models\CategoriaDespesa;
use App\Modules\Operacao\Pinhabel\Models\SubcategoriaDespesa;

/**
 * Categorias e subcategorias de despesa (PB02): a parte "catálogo hierárquico" do lib/despesas.mjs
 * da Pinhabel. Os ids que as telas recebem são os públicos (ULID).
 */
final readonly class CatalogoDespesas
{
    use Dados;

    /** Categorias que não contam como gasto operacional. */
    public const NAO_OPERACIONAIS = ['Sócios e distribuição de lucros'];

    public function __construct(private AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function listarCatalogoDespesa(array $dados): array
    {
        $categorias = CategoriaDespesa::query()->with('subcategorias')->get()
            ->sort(fn (CategoriaDespesa $a, CategoriaDespesa $b): int => [$a->ordem, $a->nome] <=> [$b->ordem, $b->nome])
            ->map(fn (CategoriaDespesa $c): array => [
                'id' => $c->public_id,
                'nome' => $c->nome,
                'ordem' => $c->ordem,
                'subs' => $c->subcategorias
                    ->sort(fn (SubcategoriaDespesa $a, SubcategoriaDespesa $b): int => [$a->ordem, $a->nome] <=> [$b->ordem, $b->nome])
                    ->map(fn (SubcategoriaDespesa $s): array => ['id' => $s->public_id, 'nome' => $s->nome, 'ordem' => $s->ordem])
                    ->values()->all(),
            ])->values()->all();
        $esperado = count(self::catalogoPadrao());

        return [
            'ok' => true,
            'categorias' => $categorias,
            'total_esperado' => $esperado,
            'completo' => count($categorias) >= $esperado,
            'nao_operacionais' => self::NAO_OPERACIONAIS,
        ];
    }

    /**
     * Carga inicial: insere só o que falta do catálogo padrão (completa uma carga interrompida).
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function seedCatalogoDespesa(array $dados): array
    {
        $porNome = [];
        foreach (CategoriaDespesa::query()->with('subcategorias')->get() as $c) {
            $porNome[self::norm($c->nome)] = $c;
        }

        $catInseridas = 0;
        $subsInseridas = 0;
        $ordem = 0;
        foreach (self::catalogoPadrao() as $nome => $subs) {
            $categoria = $porNome[self::norm($nome)] ?? null;
            if ($categoria === null) {
                $categoria = CategoriaDespesa::query()->create(['nome' => $nome, 'ordem' => $ordem]);
                $categoria->setRelation('subcategorias', $categoria->newCollection());
                $porNome[self::norm($nome)] = $categoria;
                $catInseridas++;
            }
            $ja = $categoria->subcategorias->map(fn (SubcategoriaDespesa $s): string => self::norm($s->nome))->all();
            foreach ($subs as $i => $sub) {
                if (! in_array(self::norm($sub), $ja, true)) {
                    SubcategoriaDespesa::query()->create(['categoria_id' => $categoria->id, 'nome' => $sub, 'ordem' => $i]);
                    $subsInseridas++;
                }
            }
            $ordem++;
        }
        if ($catInseridas > 0 || $subsInseridas > 0) {
            $this->audit->record('operacao_pinhabel.categoria_despesa.semeadas', after: ['categorias' => $catInseridas, 'subcategorias' => $subsInseridas]);
        }

        return ['ok' => true, 'cat_inseridas' => $catInseridas, 'subs_inseridas' => $subsInseridas, 'total_categorias' => count($porNome)];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function cadastrarCategoriaDespesa(array $dados): array
    {
        $nome = $this->texto($dados, 'nome') ?? throw new AcaoRecusada('nome obrigatório');
        foreach (CategoriaDespesa::query()->get() as $c) {
            if (self::norm($c->nome) === self::norm($nome)) {
                return ['ok' => true, 'id' => $c->public_id, 'jaExistia' => true];
            }
        }
        $categoria = CategoriaDespesa::query()->create(['nome' => $nome, 'ordem' => $this->inteiro($dados, 'ordem', 999)]);
        $this->audit->record('operacao_pinhabel.categoria_despesa.cadastrada', $categoria, after: ['nome' => $nome]);

        return ['ok' => true, 'id' => $categoria->public_id];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function atualizarCategoriaDespesa(array $dados): array
    {
        $id = $this->texto($dados, 'id', 26);
        $nome = $this->texto($dados, 'nome');
        if ($id === null || $nome === null) {
            throw new AcaoRecusada('id e nome obrigatórios');
        }
        $categoria = CategoriaDespesa::query()->where('public_id', $id)->first();
        if ($categoria !== null) {
            $categoria->update(['nome' => $nome]);
            $this->audit->record('operacao_pinhabel.categoria_despesa.renomeada', $categoria, after: ['nome' => $nome]);
        }

        return ['ok' => true, 'renomeado' => $nome];
    }

    /**
     * A categoria sai com as subcategorias; lançamentos antigos guardam só o texto.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function removerCategoriaDespesa(array $dados): array
    {
        $id = $this->texto($dados, 'id', 26) ?? throw new AcaoRecusada('id obrigatório');
        $categoria = CategoriaDespesa::query()->where('public_id', $id)->first();
        if ($categoria !== null) {
            $categoria->subcategorias()->delete();
            $categoria->delete();
            $this->audit->record('operacao_pinhabel.categoria_despesa.removida', $categoria, after: ['nome' => $categoria->nome]);
        }

        return ['ok' => true];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function cadastrarSubcategoriaDespesa(array $dados): array
    {
        $categoriaId = $this->texto($dados, 'categoria_id', 26) ?? $this->texto($dados, 'categoriaId', 26);
        $nome = $this->texto($dados, 'nome');
        if ($categoriaId === null || $nome === null) {
            throw new AcaoRecusada('categoria_id e nome obrigatórios');
        }
        $categoria = CategoriaDespesa::query()->with('subcategorias')->where('public_id', $categoriaId)->first()
            ?? throw new AcaoRecusada('categoria não encontrada');
        foreach ($categoria->subcategorias as $s) {
            if (self::norm($s->nome) === self::norm($nome)) {
                return ['ok' => true, 'id' => $s->public_id, 'jaExistia' => true];
            }
        }
        $sub = SubcategoriaDespesa::query()->create(['categoria_id' => $categoria->id, 'nome' => $nome, 'ordem' => $this->inteiro($dados, 'ordem', 999)]);
        $this->audit->record('operacao_pinhabel.subcategoria_despesa.cadastrada', $sub, after: ['nome' => $nome]);

        return ['ok' => true, 'id' => $sub->public_id];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function atualizarSubcategoriaDespesa(array $dados): array
    {
        $id = $this->texto($dados, 'id', 26);
        $nome = $this->texto($dados, 'nome');
        if ($id === null || $nome === null) {
            throw new AcaoRecusada('id e nome obrigatórios');
        }
        $sub = SubcategoriaDespesa::query()->where('public_id', $id)->first();
        if ($sub !== null) {
            $sub->update(['nome' => $nome]);
            $this->audit->record('operacao_pinhabel.subcategoria_despesa.renomeada', $sub, after: ['nome' => $nome]);
        }

        return ['ok' => true, 'renomeado' => $nome];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function removerSubcategoriaDespesa(array $dados): array
    {
        $id = $this->texto($dados, 'id', 26) ?? throw new AcaoRecusada('id obrigatório');
        $sub = SubcategoriaDespesa::query()->where('public_id', $id)->first();
        if ($sub !== null) {
            $sub->delete();
            $this->audit->record('operacao_pinhabel.subcategoria_despesa.removida', $sub, after: ['nome' => $sub->nome]);
        }

        return ['ok' => true];
    }

    /** @return array<string, list<string>> */
    private static function catalogoPadrao(): array
    {
        /** @var array<string, list<string>> */
        return require dirname(__DIR__).'/Dados/catalogo-despesas.php';
    }
}
