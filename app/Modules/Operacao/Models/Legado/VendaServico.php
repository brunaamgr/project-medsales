<?php

namespace App\Modules\Operacao\Models\Legado;

use App\Core\Tenancy\BelongsToTenant;
use App\Shared\Support\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Pacote de Protocolo (legado: vendas_servicos).
 *
 * @property int $id
 * @property string $public_id
 * @property string $codigo
 * @property string|null $status
 */
#[Table('op_vendas_servicos')]
#[Fillable(['codigo', 'data', 'paciente', 'paciente_codigo', 'consultora', 'servico', 'valor', 'status', 'tempo_meses', 'operador', 'observacao'])]
class VendaServico extends Model
{
    use BelongsToTenant, HasPublicId;
}
