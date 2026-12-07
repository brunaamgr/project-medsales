<?php

namespace App\Modules\Operacao\Pinhabel\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Shared\Support\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Lote de injetável (legado: mounjaro_lotes), código LT0001 em diante; saldo na unidade do produto (mg).
 *
 * @property int $id
 * @property string $public_id
 * @property string $codigo
 * @property int $produto_id
 * @property string $numero_lote
 * @property string|null $dose
 * @property Carbon|null $data_fabricacao
 * @property Carbon $data_validade
 * @property string $quantidade_inicial
 * @property string $quantidade_disponivel
 * @property string|null $valor_unitario
 * @property string|null $valor_total
 * @property Carbon $data_entrada
 * @property string|null $fornecedor
 * @property string|null $numero_nf
 * @property string|null $local_armazenamento
 * @property string|null $responsavel
 * @property string|null $observacoes
 * @property string $situacao
 */
#[Table('pin_injetaveis_lotes')]
#[Fillable(['codigo', 'produto_id', 'numero_lote', 'dose', 'data_fabricacao', 'data_validade', 'quantidade_inicial', 'quantidade_disponivel', 'valor_unitario', 'valor_total', 'data_entrada', 'fornecedor', 'numero_nf', 'local_armazenamento', 'responsavel', 'observacoes', 'situacao'])]
class InjetavelLote extends Model
{
    use BelongsToTenant, HasPublicId;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'data_fabricacao' => 'date',
            'data_validade' => 'date',
            'data_entrada' => 'date',
            'quantidade_inicial' => 'decimal:3',
            'quantidade_disponivel' => 'decimal:3',
            'valor_unitario' => 'decimal:6',
            'valor_total' => 'decimal:2',
        ];
    }
}
