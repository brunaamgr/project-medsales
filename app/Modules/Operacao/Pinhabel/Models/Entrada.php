<?php

namespace App\Modules\Operacao\Pinhabel\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Shared\Support\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Entrada do caixa da Pinhabel (legado: entradas). A chave K-XXXXXXXX é a do legado;
 * id_referencia aponta para o código da consulta (CS) ou da cirurgia (C).
 *
 * @property int $id
 * @property string $public_id
 * @property string $chave
 * @property string|null $id_paciente
 * @property string|null $id_referencia
 * @property Carbon|null $data
 * @property string|null $paciente
 * @property string|null $origem
 * @property string|null $forma_pagamento
 * @property int $parcelas
 * @property string $valor
 * @property string|null $tipo
 * @property string|null $tipo_lancamento
 * @property string $status
 * @property string|null $nf_solicitada
 * @property string|null $status_nf
 * @property string|null $valor_nf
 * @property Carbon|null $data_envio_nf
 */
#[Table('pin_entradas')]
#[Fillable(['chave', 'id_paciente', 'id_referencia', 'data', 'paciente', 'origem', 'forma_pagamento', 'parcelas', 'valor', 'tipo', 'tipo_lancamento', 'status', 'nf_solicitada', 'status_nf', 'valor_nf', 'data_envio_nf'])]
class Entrada extends Model
{
    use BelongsToTenant, HasPublicId;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'data' => 'date',
            'data_envio_nf' => 'date',
            'parcelas' => 'integer',
            'valor' => 'decimal:2',
            'valor_nf' => 'decimal:2',
        ];
    }
}
