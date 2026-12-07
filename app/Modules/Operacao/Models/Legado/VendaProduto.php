<?php

namespace App\Modules\Operacao\Models\Legado;

use App\Core\Tenancy\BelongsToTenant;
use App\Shared\Support\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Venda de produto da cópia da Operação (legado: operacao_venda_produtos). Não baixa estoque.
 *
 * @property int $id
 * @property string $public_id
 * @property string $codigo
 * @property string|null $paciente_codigo
 * @property string|null $paciente
 * @property string|null $produto
 * @property string|null $data_venda
 * @property string $valor
 * @property string|null $status
 * @property string|null $forma_pagamento
 * @property int $parcelas
 */
#[Table('op_venda_produtos')]
#[Fillable(['codigo', 'paciente_codigo', 'paciente', 'produto', 'data_venda', 'valor', 'status', 'forma_pagamento', 'parcelas', 'operador'])]
class VendaProduto extends Model
{
    use BelongsToTenant, HasPublicId;
}
