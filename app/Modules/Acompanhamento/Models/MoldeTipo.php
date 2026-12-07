<?php

namespace App\Modules\Acompanhamento\Models;

use App\Core\Tenancy\BelongsToTenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Tipo do molde da agenda (marca d'água).
 * Cópia do Acompanhamento (ADR 0013); legado: nutri_molde_tipos.
 *
 * @property string $id
 * @property string $nome
 * @property string $cor
 * @property int $ordem
 * @property CarbonInterface|null $atualizado_em
 */
#[Table('ac_molde_tipos')]
class MoldeTipo extends Model
{
    use BelongsToTenant, HasUlids;

    public $timestamps = false;

    /** Tudo que entra vem das ações da API, que validam antes. */
    protected $guarded = ['tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['atualizado_em' => 'datetime'];
    }
}
