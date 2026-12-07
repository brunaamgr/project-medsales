<?php

namespace App\Modules\Operacao\Models\Legado;

use App\Core\Tenancy\BelongsToTenant;
use App\Shared\Support\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Orçamento da cópia da Operação (legado: operacao_orcamentos).
 *
 * @property int $id
 * @property string $public_id
 * @property string $codigo_servico
 * @property string|null $paciente_codigo
 * @property string|null $paciente
 * @property string|null $categoria
 * @property string|null $tipo
 * @property string|null $tempo_meses
 * @property string|null $data
 * @property string $valor
 * @property string|null $status
 * @property string|null $observacao
 */
#[Table('op_orcamentos')]
#[Fillable(['codigo_servico', 'paciente_codigo', 'paciente', 'categoria', 'tipo', 'tempo_meses', 'data', 'valor', 'status', 'operador', 'observacao', 'sessoes'])]
class Orcamento extends Model
{
    use BelongsToTenant, HasPublicId;
}
