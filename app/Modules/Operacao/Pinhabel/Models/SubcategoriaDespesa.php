<?php

namespace App\Modules\Operacao\Pinhabel\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Shared\Support\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Subcategoria de despesa da Pinhabel (legado: catalogo_subcategorias_despesa).
 *
 * @property int $id
 * @property string $public_id
 * @property int $categoria_id
 * @property string $nome
 * @property int $ordem
 */
#[Table('pin_subcategorias_despesa')]
#[Fillable(['categoria_id', 'nome', 'ordem'])]
class SubcategoriaDespesa extends Model
{
    use BelongsToTenant, HasPublicId;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['ordem' => 'integer'];
    }
}
