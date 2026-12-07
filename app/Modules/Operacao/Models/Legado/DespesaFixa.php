<?php

namespace App\Modules\Operacao\Models\Legado;

use App\Core\Tenancy\BelongsToTenant;
use App\Shared\Support\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Despesa que se repete (legado: despesas_fixas).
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
#[Table('op_despesas_fixas')]
#[Fillable(['nome', 'valor_padrao', 'observacao', 'categoria', 'subcategoria', 'forma_pagamento', 'recorrencia', 'dia_vencimento', 'ativo'])]
class DespesaFixa extends Model
{
    use BelongsToTenant, HasPublicId;

    public const RECORRENCIAS = ['semanal', 'mensal', 'semestral', 'anual'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['ativo' => 'boolean', 'dia_vencimento' => 'integer'];
    }
}
