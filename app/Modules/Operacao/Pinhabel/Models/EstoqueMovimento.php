<?php

namespace App\Modules\Operacao\Pinhabel\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Shared\Support\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Movimento do estoque de produtos (legado: estoque_movimentos): Entrada (compra, estorno)
 * ou Saida (venda). O saldo é a soma das entradas menos a das saídas por produto e numeração.
 *
 * @property int $id
 * @property string $public_id
 * @property string $chave
 * @property string $produto
 * @property string $numeracao
 * @property string $tipo
 * @property int $quantidade
 * @property Carbon $data
 * @property string|null $origem
 * @property string|null $observacao
 * @property string|null $operador
 */
#[Table('pin_estoque_movimentos')]
#[Fillable(['chave', 'produto', 'numeracao', 'tipo', 'quantidade', 'data', 'origem', 'observacao', 'operador'])]
class EstoqueMovimento extends Model
{
    use BelongsToTenant, HasPublicId;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['data' => 'date', 'quantidade' => 'integer'];
    }
}
