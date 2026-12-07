<?php

namespace App\Modules\Acompanhamento\Models;

use App\Core\Tenancy\BelongsToTenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Convite de acesso da paciente (vale 14 dias; o novo invalida o anterior). Só o hash do token fica no banco.
 * Cópia do Acompanhamento (ADR 0013); legado: nutri_convites. A geração chega no AC04/AC07.
 *
 * @property string $id
 * @property string $paciente_id
 * @property string $token_hash
 * @property CarbonInterface $expira_em
 * @property CarbonInterface|null $usado_em
 * @property CarbonInterface $criado_em
 */
#[Table('ac_convites')]
class Convite extends Model
{
    use BelongsToTenant, HasUlids;

    public $timestamps = false;

    /** Tudo que entra vem das ações da API, que validam antes. */
    protected $guarded = ['tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['expira_em' => 'datetime', 'usado_em' => 'datetime', 'criado_em' => 'datetime'];
    }
}
