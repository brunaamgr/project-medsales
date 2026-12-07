<?php

namespace App\Modules\Operacao\Models\Legado;

use App\Core\Tenancy\BelongsToTenant;
use App\Shared\Support\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $public_id
 * @property int $categoria_id
 * @property string $nome
 * @property int $ordem
 */
#[Table('op_subcategorias_despesa')]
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
