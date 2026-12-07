<?php

namespace App\Modules\Operacao\Pinhabel\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Shared\Support\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Categoria de despesa da Pinhabel (legado: catalogo_categorias_despesa).
 *
 * @property int $id
 * @property string $public_id
 * @property string $nome
 * @property int $ordem
 * @property-read Collection<int, SubcategoriaDespesa> $subcategorias
 */
#[Table('pin_categorias_despesa')]
#[Fillable(['nome', 'ordem'])]
class CategoriaDespesa extends Model
{
    use BelongsToTenant, HasPublicId;

    /** @return HasMany<SubcategoriaDespesa, $this> */
    public function subcategorias(): HasMany
    {
        return $this->hasMany(SubcategoriaDespesa::class, 'categoria_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['ordem' => 'integer'];
    }
}
