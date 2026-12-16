<?php

namespace App\Modules\Scripts\Models;

use App\Core\Tenancy\BelongsToTenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Bloco de mensagens prontas de um momento da conversa (ADR 0021). Legado: scripts_categorias.
 *
 * @property string $id
 * @property int $tenant_id
 * @property string $profissional_id
 * @property string|null $tipo_id
 * @property string $nome
 * @property string $objetivo
 * @property list<array{id: string, texto: string, preferencia: string}> $mensagens
 * @property CarbonInterface|null $criado_em
 */
#[Table('scripts_categorias')]
class Categoria extends Model
{
    use BelongsToTenant, HasUlids;

    public $timestamps = false;

    protected $guarded = ['tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['mensagens' => 'array', 'criado_em' => 'datetime'];
    }
}
