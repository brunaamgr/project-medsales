<?php

namespace App\Modules\Acompanhamento\Models;

use App\Core\Tenancy\BelongsToTenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Modelo de protocolo da clínica: lista de condutas (título, detalhe, frequência, duração, horário)
 * que a equipe aplica no plano da paciente. Cópia do Acompanhamento (ADR 0013); legado:
 * nutri_modelos_protocolo.
 *
 * @property string $id
 * @property string $nome
 * @property list<array<string, mixed>> $itens
 * @property CarbonInterface|null $criado_em
 */
#[Table('ac_modelos_protocolo')]
class ModeloProtocolo extends Model
{
    use BelongsToTenant, HasUlids;

    public $timestamps = false;

    /** Tudo que entra vem das ações da API, que validam antes. */
    protected $guarded = ['tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['itens' => 'array', 'criado_em' => 'datetime'];
    }
}
