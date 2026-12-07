<?php

namespace App\Modules\Acompanhamento\Models;

use App\Core\Tenancy\BelongsToTenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Próxima consulta ou tecnologia de um atendimento (a paciente vê no app).
 * Cópia do Acompanhamento (ADR 0013); legado: nutri_agendamentos.
 *
 * @property string $id
 * @property string $paciente_id
 * @property string $acompanhamento_id
 * @property string $tipo
 * @property string|null $profissional
 * @property string|null $descricao
 * @property CarbonInterface|null $data_prevista
 * @property bool $feito
 * @property int|null $ordem
 */
#[Table('ac_agendamentos')]
class Agendamento extends Model
{
    use BelongsToTenant, HasUlids;

    public $timestamps = false;

    /** Tudo que entra vem das ações da API, que validam antes. */
    protected $guarded = ['tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['data_prevista' => 'date', 'feito' => 'boolean', 'ordem' => 'integer'];
    }
}
