<?php

namespace App\Modules\Operacao\Models\Legado;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Item de menu suspenso da cópia da Operação (ADR 0012).
 *
 * @property int $id
 * @property string $tipo
 * @property string $nome
 */
#[Table('op_catalogos')]
#[Fillable(['tipo', 'nome', 'valor'])]
class Catalogo extends Model
{
    use BelongsToTenant;
}
