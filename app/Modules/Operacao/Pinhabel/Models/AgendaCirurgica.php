<?php

namespace App\Modules\Operacao\Pinhabel\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Shared\Support\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Cirurgia agendada da Pinhabel (legado: agenda_cirurgica), com o código CG do legado.
 *
 * @property int $id
 * @property string $codigo
 * @property Carbon|null $data
 * @property string|null $horario
 * @property string $paciente
 * @property string|null $hospital
 * @property string|null $procedimento
 * @property string|null $telefone
 * @property string|null $convenio
 * @property string|null $medico
 * @property string|null $descricao
 * @property string|null $observacoes
 * @property string|null $calendar_event_id
 * @property string $status
 */
#[Table('pin_agenda_cirurgica')]
#[Fillable(['codigo', 'data', 'horario', 'paciente', 'telefone', 'convenio', 'hospital', 'procedimento', 'medico', 'descricao', 'observacoes', 'status', 'calendar_event_id'])]
class AgendaCirurgica extends Model
{
    use BelongsToTenant, HasPublicId;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['data' => 'date'];
    }
}
