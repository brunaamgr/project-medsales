<?php

namespace App\Modules\Operacao\Models\Legado;

use App\Core\Tenancy\BelongsToTenant;
use App\Shared\Support\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Entrada ou saída de estoque (legado: operacao_estoque_movimentos). O saldo é a soma por produto, lote e validade.
 *
 * @property int $id
 * @property string $public_id
 * @property string $tipo
 * @property string $produto
 * @property string|null $categoria
 * @property string $quantidade
 * @property string|null $lote
 * @property string|null $validade
 * @property string|null $custo_unitario
 * @property string|null $data
 */
#[Table('op_estoque_movimentos')]
#[Fillable(['tipo', 'produto', 'categoria', 'quantidade', 'lote', 'validade', 'custo_unitario', 'origem', 'ref_id', 'data', 'observacao', 'operador'])]
class EstoqueMovimento extends Model
{
    use BelongsToTenant, HasPublicId;
}
