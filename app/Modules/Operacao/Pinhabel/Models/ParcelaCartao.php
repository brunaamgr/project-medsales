<?php

namespace App\Modules\Operacao\Pinhabel\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Shared\Support\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Parcela futura de um pagamento no crédito (legado: parcelas_cartao), com a chave da entrada.
 *
 * @property int $id
 * @property string $chave
 * @property Carbon $data
 * @property string $valor_parcela
 * @property int $parcelas
 */
#[Table('pin_parcelas_cartao')]
#[Fillable(['chave', 'id_paciente', 'id_cirurgia', 'data', 'paciente', 'valor_parcela', 'parcelas'])]
class ParcelaCartao extends Model
{
    use BelongsToTenant, HasPublicId;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['data' => 'date', 'valor_parcela' => 'decimal:2', 'parcelas' => 'integer'];
    }
}
