<?php

namespace App\Modules\PainelControle\Models;

use App\Core\Tenancy\BelongsToTenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Totais do Google Ads na última leitura (GE2, ADR 0022). Não há dado de pessoa aqui.
 *
 * @property int $id
 * @property int $tenant_id
 * @property list<array{mes: string, nome: string, investimento: float, impressoes: int, cliques: int}>|null $meses
 * @property list<array{termo: string, cliques: int, impressoes: int, ctr: float}>|null $termos
 * @property CarbonInterface|null $lido_em última leitura que deu certo
 * @property string|null $erro motivo da última falha; vazio quando a última deu certo
 */
#[Table('painelcontrole_ads')]
class LeituraAds extends Model
{
    use BelongsToTenant;

    protected $guarded = ['tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['meses' => 'array', 'termos' => 'array', 'lido_em' => 'datetime'];
    }
}
