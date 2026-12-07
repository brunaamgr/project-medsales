<?php

namespace App\Modules\Operacao\Pinhabel\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Shared\Support\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Pedido de cirurgia da Pinhabel (legado: pedidos_cirurgia), com o código PC do legado.
 *
 * @property int $id
 * @property string $public_id
 * @property string $codigo
 * @property Carbon|null $data_pedido
 * @property string $paciente
 * @property string|null $convenio
 * @property string $status
 * @property string|null $consultora
 * @property string|null $observacoes
 * @property string|null $historico
 * @property bool $concluido
 * @property Carbon|null $created_at
 */
#[Table('pin_pedidos_cirurgia')]
#[Fillable(['codigo', 'data_pedido', 'paciente', 'convenio', 'status', 'consultora', 'observacoes', 'historico', 'concluido'])]
class PedidoCirurgia extends Model
{
    use BelongsToTenant, HasPublicId;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['data_pedido' => 'date', 'concluido' => 'boolean'];
    }
}
