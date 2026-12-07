<?php

namespace App\Modules\Operacao\Pinhabel\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Shared\Support\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Saída do caixa da Pinhabel (legado: saidas). A chave K-XXXXXXXX é a do legado; pendente = gerada por despesa fixa e ainda não confirmada.
 *
 * @property int $id
 * @property string $public_id
 * @property string $chave
 * @property Carbon|null $data
 * @property string|null $descricao
 * @property string|null $categoria
 * @property string|null $subcategoria
 * @property string|null $beneficiario
 * @property string|null $observacao
 * @property string $valor
 * @property string|null $forma_pagamento
 * @property int $parcelas
 * @property Carbon|null $mes_competencia
 * @property Carbon|null $data_vencimento
 * @property int|null $despesa_fixa_id
 * @property bool $pendente_confirmacao
 * @property string $status
 * @property Carbon|null $created_at
 */
#[Table('pin_saidas')]
#[Fillable(['chave', 'data', 'descricao', 'categoria', 'subcategoria', 'beneficiario', 'observacao', 'valor', 'forma_pagamento', 'parcelas', 'mes_competencia', 'data_vencimento', 'despesa_fixa_id', 'pendente_confirmacao', 'status'])]
class Saida extends Model
{
    use BelongsToTenant, HasPublicId;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'data' => 'date',
            'mes_competencia' => 'date',
            'data_vencimento' => 'date',
            'valor' => 'decimal:2',
            'parcelas' => 'integer',
            'despesa_fixa_id' => 'integer',
            'pendente_confirmacao' => 'boolean',
        ];
    }
}
