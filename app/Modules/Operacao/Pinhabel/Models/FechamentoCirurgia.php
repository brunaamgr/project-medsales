<?php

namespace App\Modules\Operacao\Pinhabel\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Shared\Support\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Cirurgia fechada da Pinhabel (legado: fechamento_cirurgia), com o código C do legado.
 * data_cirurgia é texto, como no legado: data ou situação ("a combinar").
 *
 * @property int $id
 * @property string $codigo
 * @property string|null $id_paciente
 * @property string $paciente
 * @property string|null $consultora
 * @property Carbon|null $data_fechamento
 * @property string|null $data_cirurgia
 * @property string $valor
 * @property string $valor_reserva
 * @property string $status
 */
#[Table('pin_fechamentos_cirurgia')]
#[Fillable(['codigo', 'id_paciente', 'paciente', 'consultora', 'data_fechamento', 'data_cirurgia', 'valor', 'valor_reserva', 'status', 'nf_solicitada', 'status_nf', 'valor_nf', 'data_envio_nf'])]
class FechamentoCirurgia extends Model
{
    use BelongsToTenant, HasPublicId;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'data_fechamento' => 'date',
            'data_envio_nf' => 'date',
            'valor' => 'decimal:2',
            'valor_reserva' => 'decimal:2',
            'valor_nf' => 'decimal:2',
        ];
    }
}
