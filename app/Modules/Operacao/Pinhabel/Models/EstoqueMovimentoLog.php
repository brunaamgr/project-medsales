<?php

namespace App\Modules\Operacao\Pinhabel\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Shared\Support\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Alteração de uma compra do estoque (legado: estoque_movimentos_log): um campo por linha.
 *
 * @property int $id
 * @property int $movimento_id
 * @property string $campo
 * @property string|null $valor_antigo
 * @property string|null $valor_novo
 * @property string|null $operador
 * @property Carbon|null $created_at
 */
#[Table('pin_estoque_movimentos_log')]
#[Fillable(['movimento_id', 'campo', 'valor_antigo', 'valor_novo', 'operador'])]
class EstoqueMovimentoLog extends Model
{
    use BelongsToTenant, HasPublicId;
}
