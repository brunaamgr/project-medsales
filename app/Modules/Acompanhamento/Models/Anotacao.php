<?php

namespace App\Modules\Acompanhamento\Models;

use App\Core\Tenancy\BelongsToTenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Anotação clínica privada da ficha (a paciente nunca vê).
 * Cópia do Acompanhamento (ADR 0013); legado: nutri_anotacoes.
 *
 * @property string $id
 * @property string $paciente_id
 * @property string $texto
 * @property CarbonInterface $criada_em
 * @property string|null $autora
 */
#[Table('ac_anotacoes')]
class Anotacao extends Model
{
    use BelongsToTenant, HasUlids;

    public $timestamps = false;

    /** Tudo que entra vem das ações da API, que validam antes. */
    protected $guarded = ['tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['criada_em' => 'datetime'];
    }
}
