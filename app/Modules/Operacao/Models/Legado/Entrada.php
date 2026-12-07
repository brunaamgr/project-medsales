<?php

namespace App\Modules\Operacao\Models\Legado;

use App\Core\Tenancy\BelongsToTenant;
use App\Shared\Support\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Entrada financeira da cópia da Operação (legado: operacao_entradas). As telas de Entradas vêm no MC04.
 *
 * @property int $id
 * @property string $public_id
 * @property string $codigo
 * @property string|null $paciente_codigo
 * @property string|null $paciente
 * @property string|null $codigo_servico
 * @property string|null $tipo_entrada_id
 * @property string|null $data
 * @property string|null $forma_pagamento
 * @property int $parcelas
 * @property string $valor
 * @property string|null $chave
 * @property string|null $tipo_entrada
 * @property string $status_pagamento
 */
#[Table('op_entradas')]
#[Fillable([
    'codigo', 'paciente_codigo', 'paciente', 'codigo_servico', 'tipo_entrada_id', 'data', 'forma_pagamento', 'parcelas',
    'valor', 'chave', 'tipo_entrada', 'operador', 'status_pagamento',
])]
class Entrada extends Model
{
    use BelongsToTenant, HasPublicId;
}
