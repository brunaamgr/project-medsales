<?php

namespace App\Modules\Operacao\Pinhabel\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Shared\Support\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Modelo de despesa recorrente da Pinhabel (legado: despesas_fixas): gera saídas pendentes.
 *
 * @property int $id
 * @property string $public_id
 * @property string $nome
 * @property string|null $valor_padrao
 * @property string|null $observacao
 * @property string|null $categoria
 * @property string|null $subcategoria
 * @property string|null $forma_pagamento
 * @property string $recorrencia
 * @property int|null $dia_vencimento
 * @property bool $ativo
 * @property Carbon|null $created_at
 */
#[Table('pin_despesas_fixas')]
#[Fillable(['nome', 'valor_padrao', 'observacao', 'categoria', 'subcategoria', 'forma_pagamento', 'recorrencia', 'dia_vencimento', 'ativo'])]
class DespesaFixa extends Model
{
    use BelongsToTenant, HasPublicId;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'valor_padrao' => 'decimal:2',
            'dia_vencimento' => 'integer',
            'ativo' => 'boolean',
        ];
    }
}
