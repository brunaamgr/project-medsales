<?php

namespace App\Modules\Operacao\Models\Legado;

use App\Core\Tenancy\BelongsToTenant;
use App\Shared\Support\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Beneficiário das saídas (legado: beneficiarios). O vínculo com as saídas é pelo texto.
 *
 * @property int $id
 * @property string $public_id
 * @property string $nome
 * @property string|null $categoria_padrao
 * @property string|null $subcategoria_padrao
 * @property bool $sem_padrao
 */
#[Table('op_beneficiarios')]
#[Fillable(['nome', 'categoria_padrao', 'subcategoria_padrao', 'sem_padrao'])]
class Beneficiario extends Model
{
    use BelongsToTenant, HasPublicId;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['sem_padrao' => 'boolean'];
    }
}
