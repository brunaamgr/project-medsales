<?php

namespace App\Modules\PainelControle\Models;

use App\Core\Tenancy\BelongsToTenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Lead do Kommo, só com o que os gráficos usam (ADR 0022). Nome e telefone não são guardados.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $kommo_id
 * @property string|null $funil
 * @property string|null $etapa
 * @property bool|null $site_sim
 * @property list<string> $tags
 * @property CarbonInterface|null $data_criada
 * @property CarbonInterface|null $data_modificada
 * @property CarbonInterface|null $data_agendamento
 */
#[Table('painelcontrole_leads')]
class Lead extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $guarded = ['tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['kommo_id' => 'integer', 'site_sim' => 'boolean', 'tags' => 'array', 'data_criada' => 'datetime', 'data_modificada' => 'datetime', 'data_agendamento' => 'datetime'];
    }
}
