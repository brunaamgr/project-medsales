<?php

namespace App\Modules\Operacao\Pinhabel\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Shared\Support\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Consulta da Pinhabel (legado: consultas), com o código CS do legado.
 *
 * @property int $id
 * @property string $codigo
 * @property int|null $paciente_id
 * @property string $paciente
 * @property Carbon|null $data_agendamento
 * @property Carbon|null $data_consulta
 * @property string|null $consultora
 * @property string $medico
 * @property string|null $tipo_consulta
 * @property string|null $tipo_atendimento
 * @property string|null $reserva
 * @property string|null $local
 * @property string $valor_consulta
 * @property string|null $nf_solicitada
 * @property string|null $status_nf
 * @property string|null $valor_nf
 * @property Carbon|null $data_envio_nf
 * @property string $status
 */
#[Table('pin_consultas')]
#[Fillable(['codigo', 'paciente_id', 'paciente', 'data_agendamento', 'data_consulta', 'consultora', 'medico', 'tipo_atendimento', 'reserva', 'tipo_consulta', 'local', 'valor_consulta', 'nf_solicitada', 'status_nf', 'valor_nf', 'data_envio_nf', 'status'])]
class Consulta extends Model
{
    use BelongsToTenant, HasPublicId;

    /** @return BelongsTo<Paciente, $this> */
    public function pacienteCadastro(): BelongsTo
    {
        return $this->belongsTo(Paciente::class, 'paciente_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'data_agendamento' => 'date',
            'data_consulta' => 'date',
            'data_envio_nf' => 'date',
            'valor_consulta' => 'decimal:2',
            'valor_nf' => 'decimal:2',
        ];
    }
}
