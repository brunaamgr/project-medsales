<?php

namespace App\Modules\Operacao\Models\Legado;

use App\Core\Tenancy\BelongsToTenant;
use App\Shared\Support\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Pacote de Cirurgia (legado: fechamento_cirurgia). A data da cirurgia é preenchida depois.
 *
 * @property int $id
 * @property string $public_id
 * @property string $codigo
 * @property string|null $status
 */
#[Table('op_fechamentos_cirurgia')]
#[Fillable(['codigo', 'paciente', 'paciente_codigo', 'consultora', 'tipo', 'valor', 'data_fechamento', 'status', 'operador', 'observacao'])]
class FechamentoCirurgia extends Model
{
    use BelongsToTenant, HasPublicId;
}
