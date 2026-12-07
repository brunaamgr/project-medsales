<?php

namespace App\Modules\Operacao\Pinhabel\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Shared\Support\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Venda de produto da Pinhabel (legado: vendas_produtos), código PR0001 em diante.
 *
 * @property int $id
 * @property string $public_id
 * @property string $codigo
 * @property Carbon|null $data
 * @property string|null $paciente
 * @property string|null $consultora
 * @property string|null $produto
 * @property string|null $numeracao
 * @property string $valor
 * @property string|null $forma_pagamento
 * @property string $comissao
 * @property string $orcamento
 * @property string $status
 */
#[Table('pin_vendas_produtos')]
#[Fillable(['codigo', 'data', 'paciente', 'consultora', 'produto', 'numeracao', 'valor', 'forma_pagamento', 'comissao', 'orcamento', 'status', 'nf_solicitada', 'status_nf', 'valor_nf', 'data_envio_nf'])]
class VendaProduto extends Model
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
