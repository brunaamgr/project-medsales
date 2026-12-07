<?php

namespace App\Modules\Operacao\Pinhabel\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Shared\Support\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Aplicação de injetável para o Painel Central (legado: aplicacoes_mounjaro); lote_baixas guarda quanto saiu de cada lote.
 *
 * @property int $id
 * @property string $public_id
 * @property string $origem_estoque
 * @property Carbon $data
 * @property string $paciente
 * @property string $quantidade
 * @property string|null $lote
 * @property string $status
 * @property list<array{lote_id: string, qtd: float}>|null $lote_baixas
 */
#[Table('pin_aplicacoes_injetaveis')]
#[Fillable(['data', 'paciente', 'quantidade', 'lote', 'status', 'origem_estoque', 'lote_baixas'])]
class AplicacaoInjetavel extends Model
{
    use BelongsToTenant, HasPublicId;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'data' => 'date',
            'lote_baixas' => 'array',
        ];
    }
}
