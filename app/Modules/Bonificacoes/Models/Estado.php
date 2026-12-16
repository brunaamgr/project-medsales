<?php

namespace App\Modules\Bonificacoes\Models;

use App\Core\Tenancy\BelongsToTenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * O programa de bonificação do cliente, inteiro, no formato da tela (ADR 0021). Legado: simulador_bonificacao_estado.
 *
 * @property int $id
 * @property int $tenant_id
 * @property \stdClass $estado
 * @property int $versao
 * @property int $revisao
 * @property CarbonInterface|null $atualizado_em
 */
#[Table('bonificacoes_estados')]
class Estado extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $guarded = ['tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['estado' => 'encrypted:object', 'versao' => 'integer', 'revisao' => 'integer', 'atualizado_em' => 'datetime'];
    }
}
