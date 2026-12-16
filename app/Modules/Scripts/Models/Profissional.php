<?php

namespace App\Modules\Scripts\Models;

use App\Core\Tenancy\BelongsToTenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Profissional dono de uma lista de scripts e vídeos (ADR 0021). Legado: scripts_profissionais.
 *
 * @property string $id
 * @property int $tenant_id
 * @property string $nome
 * @property CarbonInterface|null $criado_em
 */
#[Table('scripts_profissionais')]
class Profissional extends Model
{
    use BelongsToTenant, HasUlids;

    public $timestamps = false;

    protected $guarded = ['tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['criado_em' => 'datetime'];
    }
}
