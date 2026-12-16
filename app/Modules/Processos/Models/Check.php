<?php

namespace App\Modules\Processos\Models;

use App\Core\Tenancy\BelongsToTenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Tarefa da rotina marcada como feita num dia (ADR 0021). Legado: rotinas_checks.
 * "data" é o dia no fuso da clínica (AAAA-MM-DD), como no legado.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $rotina_codigo
 * @property string $pessoa
 * @property string $item_texto
 * @property string $item_hash
 * @property string $data
 * @property int|null $marcado_por
 * @property CarbonInterface|null $feito_em
 */
#[Table('processos_checks')]
class Check extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $guarded = ['tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['feito_em' => 'datetime'];
    }
}
