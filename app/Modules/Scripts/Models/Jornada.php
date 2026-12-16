<?php

namespace App\Modules\Scripts\Models;

use App\Core\Tenancy\BelongsToTenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Jornada do paciente com as etapas explicadas (ADR 0021). Legado: scripts_jornadas.
 *
 * @property string $id
 * @property int $tenant_id
 * @property string $nome
 * @property list<array{id: string, titulo: string, descricao: string}> $etapas
 * @property int $ordem
 * @property CarbonInterface|null $criado_em
 */
#[Table('scripts_jornadas')]
class Jornada extends Model
{
    use BelongsToTenant, HasUlids;

    public $timestamps = false;

    protected $guarded = ['tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['etapas' => 'array', 'ordem' => 'integer', 'criado_em' => 'datetime'];
    }
}
