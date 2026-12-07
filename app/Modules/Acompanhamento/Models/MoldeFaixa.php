<?php

namespace App\Modules\Acompanhamento\Models;

use App\Core\Tenancy\BelongsToTenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Faixa do molde: dia da semana, horário e tipo.
 * Cópia do Acompanhamento (ADR 0013); legado: nutri_molde_faixas.
 *
 * @property string $id
 * @property int $dia_semana
 * @property string $hora_inicio
 * @property string $hora_fim
 * @property string $tipo_id
 * @property CarbonInterface|null $atualizado_em
 */
#[Table('ac_molde_faixas')]
class MoldeFaixa extends Model
{
    use BelongsToTenant, HasUlids;

    public $timestamps = false;

    /** Tudo que entra vem das ações da API, que validam antes. */
    protected $guarded = ['tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['dia_semana' => 'integer', 'atualizado_em' => 'datetime'];
    }
}
