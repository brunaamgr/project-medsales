<?php

namespace App\Modules\Scripts\Models;

use App\Core\Tenancy\BelongsToTenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Tipo de atendimento, lista única da clínica (ADR 0021). Legado: scripts_tipos_atendimento.
 *
 * @property string $id
 * @property int $tenant_id
 * @property string $nome
 * @property int $ordem
 * @property CarbonInterface|null $criado_em
 */
#[Table('scripts_tipos_atendimento')]
class Tipo extends Model
{
    use BelongsToTenant, HasUlids;

    public $timestamps = false;

    protected $guarded = ['tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['ordem' => 'integer', 'criado_em' => 'datetime'];
    }
}
