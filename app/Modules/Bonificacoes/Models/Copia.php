<?php

namespace App\Modules\Bonificacoes\Models;

use App\Core\Tenancy\BelongsToTenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Cópia de segurança do programa de bonificação (ADR 0021). Legado: simulador_bonificacao_backup.
 *
 * @property int $id
 * @property int $tenant_id
 * @property \stdClass $estado
 * @property int $versao
 * @property string $motivo
 * @property CarbonInterface|null $criado_em
 */
#[Table('bonificacoes_copias')]
class Copia extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $guarded = ['tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['estado' => 'encrypted:object', 'versao' => 'integer', 'criado_em' => 'datetime'];
    }
}
