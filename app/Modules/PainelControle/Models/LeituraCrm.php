<?php

namespace App\Modules\PainelControle\Models;

use App\Core\Tenancy\BelongsToTenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Situação da última leitura do Kommo (ADR 0022).
 *
 * @property int $id
 * @property int $tenant_id
 * @property array<string, list<string>>|null $funis_etapas
 * @property CarbonInterface|null $lido_em última leitura que deu certo
 * @property string|null $erro motivo da última falha; vazio quando a última deu certo
 */
#[Table('painelcontrole_crm')]
class LeituraCrm extends Model
{
    use BelongsToTenant;

    protected $guarded = ['tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['funis_etapas' => 'array', 'lido_em' => 'datetime'];
    }
}
