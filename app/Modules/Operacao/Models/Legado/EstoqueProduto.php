<?php

namespace App\Modules\Operacao\Models\Legado;

use App\Core\Tenancy\BelongsToTenant;
use App\Shared\Support\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Produto do catálogo de estoque (legado: operacao_estoque_catalogo). Remover só desativa.
 *
 * @property int $id
 * @property string $public_id
 * @property string $nome
 * @property string $categoria
 * @property string $unidade_medida
 * @property string $estoque_minimo
 * @property bool $ativo
 * @property string|null $observacao
 */
#[Table('op_estoque_catalogo')]
#[Fillable(['nome', 'categoria', 'unidade_medida', 'estoque_minimo', 'ativo', 'observacao', 'operador'])]
class EstoqueProduto extends Model
{
    use BelongsToTenant, HasPublicId;

    public const CATEGORIAS = ['produto', 'insumo', 'injetavel'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['ativo' => 'boolean'];
    }
}
