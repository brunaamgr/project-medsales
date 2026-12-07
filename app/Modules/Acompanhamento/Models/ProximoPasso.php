<?php

namespace App\Modules\Acompanhamento\Models;

use App\Core\Tenancy\BelongsToTenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Próximo passo combinado com a paciente (retorno, exame, outro).
 * Cópia do Acompanhamento (ADR 0013); legado: nutri_proximos_passos.
 *
 * @property string $id
 * @property string $paciente_id
 * @property string|null $consulta_id
 * @property string $descricao
 * @property CarbonInterface|null $prazo
 * @property string|null $tipo
 * @property CarbonInterface|null $concluido_em
 */
#[Table('ac_proximos_passos')]
class ProximoPasso extends Model
{
    use BelongsToTenant, HasUlids;

    public $timestamps = false;

    /** Tudo que entra vem das ações da API, que validam antes. */
    protected $guarded = ['tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['prazo' => 'date', 'concluido_em' => 'datetime'];
    }
}
