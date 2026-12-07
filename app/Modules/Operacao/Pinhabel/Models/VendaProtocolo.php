<?php

namespace App\Modules\Operacao\Pinhabel\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Shared\Support\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Venda de protocolo da Pinhabel (legado: vendas_servicos), código PT0001 em diante.
 *
 * @property int $id
 * @property string $public_id
 * @property string|null $consultora
 * @property string $codigo
 * @property Carbon|null $data
 * @property string|null $paciente
 * @property string|null $servico
 * @property string $valor
 * @property string|null $forma_pagamento
 * @property string $comissao
 * @property string $status
 */
#[Table('pin_vendas_protocolos')]
#[Fillable(['codigo', 'data', 'paciente', 'consultora', 'servico', 'valor', 'forma_pagamento', 'comissao', 'status', 'nf_solicitada', 'status_nf', 'valor_nf', 'data_envio_nf'])]
class VendaProtocolo extends Model
{
    use BelongsToTenant, HasPublicId;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'data' => 'date',
            'data_envio_nf' => 'date',
            'valor' => 'decimal:2',
            'comissao' => 'decimal:2',
            'valor_nf' => 'decimal:2',
        ];
    }
}
