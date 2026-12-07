<?php

namespace App\Modules\Operacao\Models\Legado;

use App\Core\Tenancy\BelongsToTenant;
use App\Shared\Support\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Exame enviado ao laboratório (legado: operacao_laboratorio).
 *
 * @property int $id
 * @property string $public_id
 * @property string|null $data_entrega
 * @property string|null $data_retirada
 * @property string|null $local
 * @property string|null $paciente
 * @property string|null $paciente_codigo
 * @property string|null $exame
 * @property string|null $tipo_atendimento
 * @property string|null $situacao
 */
#[Table('op_laboratorio')]
#[Fillable(['data_entrega', 'data_retirada', 'local', 'paciente', 'paciente_codigo', 'exame', 'tipo_atendimento', 'situacao', 'operador'])]
class Exame extends Model
{
    use BelongsToTenant, HasPublicId;
}
