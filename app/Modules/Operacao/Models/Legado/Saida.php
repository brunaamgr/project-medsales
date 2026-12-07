<?php

namespace App\Modules\Operacao\Models\Legado;

use App\Core\Tenancy\BelongsToTenant;
use App\Shared\Support\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Saída (despesa) da cópia da Operação (legado: operacao_saidas).
 *
 * @property int $id
 * @property string $public_id
 * @property string|null $codigo
 * @property string|null $data
 * @property string $descricao
 * @property string|null $observacao
 * @property string|null $categoria
 * @property string|null $subcategoria
 * @property string|null $mes_competencia
 * @property string|null $data_vencimento
 * @property string $valor
 * @property string|null $forma_pagamento
 * @property int $parcelas
 * @property bool $parcela1_este_mes
 * @property int|null $despesa_fixa_id
 * @property bool $pendente_confirmacao
 * @property-read DespesaFixa|null $fixa
 */
#[Table('op_saidas')]
#[Fillable([
    'data', 'descricao', 'observacao', 'categoria', 'subcategoria', 'mes_competencia', 'data_vencimento', 'valor',
    'forma_pagamento', 'parcelas', 'parcela1_este_mes', 'operador', 'despesa_fixa_id', 'pendente_confirmacao',
])]
class Saida extends Model
{
    use BelongsToTenant, HasPublicId;

    /** Marca das pendentes de despesa fixa que a operadora descartou (o legado não apaga: senão seriam geradas de novo). */
    public const DESCARTADA = '[descartada pela operadora]';

    /** @return BelongsTo<DespesaFixa, $this> */
    public function fixa(): BelongsTo
    {
        return $this->belongsTo(DespesaFixa::class, 'despesa_fixa_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['parcela1_este_mes' => 'boolean', 'pendente_confirmacao' => 'boolean', 'parcelas' => 'integer', 'despesa_fixa_id' => 'integer'];
    }
}
