<?php

namespace App\Modules\Operacao\Models\Legado;

use App\Core\Tenancy\BelongsToTenant;
use App\Shared\Support\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Pacote de Acompanhamento ou Procedimento (legado: operacao_fechamentos).
 *
 * @property int $id
 * @property string $public_id
 * @property string $codigo
 * @property string|null $status
 */
#[Table('op_fechamentos')]
#[Fillable(['codigo', 'categoria', 'tipo', 'paciente', 'paciente_codigo', 'tempo_meses', 'data_fechamento', 'valor', 'status', 'operador', 'observacao'])]
class Fechamento extends Model
{
    use BelongsToTenant, HasPublicId;
}
