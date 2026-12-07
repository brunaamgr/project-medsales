<?php

namespace App\Modules\Operacao\Models\Legado;

use App\Core\Tenancy\BelongsToTenant;
use App\Shared\Support\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $public_id
 * @property string $nome
 * @property int $ordem
 * @property bool $nao_operacional
 * @property-read Collection<int, SubcategoriaDespesa> $subcategorias
 */
#[Table('op_categorias_despesa')]
#[Fillable(['nome', 'ordem', 'nao_operacional'])]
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
        return ['ordem' => 'integer', 'nao_operacional' => 'boolean'];
    }
}
