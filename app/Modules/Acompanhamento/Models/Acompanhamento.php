<?php

namespace App\Modules\Acompanhamento\Models;

use App\Core\Tenancy\BelongsToTenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Atendimento: consulta (um dia) ou acompanhamento (período).
 * Cópia do Acompanhamento (ADR 0013); legado: nutri_acompanhamentos.
 *
 * @property string $id
 * @property string $paciente_id
 * @property CarbonInterface $inicio
 * @property CarbonInterface $fim
 * @property string $status
 * @property string $modalidade
 * @property string|null $tipo_id
 * @property string|null $tipo_atendimento_id
 */
#[Table('ac_acompanhamentos')]
class Acompanhamento extends Model
{
    use BelongsToTenant, HasUlids;

    public $timestamps = false;

    /** Tudo que entra vem das ações da API, que validam antes. */
    protected $guarded = ['tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['inicio' => 'date', 'fim' => 'date'];
    }
}
