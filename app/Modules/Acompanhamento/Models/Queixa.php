<?php

namespace App\Modules\Acompanhamento\Models;

use App\Core\Tenancy\BelongsToTenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Queixa acompanhada da paciente (só a equipe vê): intensidade de 0 a 10 ou número com unidade.
 * Cópia do Acompanhamento (ADR 0013); legado: nutri_queixas.
 *
 * @property string $id
 * @property string $paciente_id
 * @property string $texto
 * @property bool $ativa
 * @property CarbonInterface $criada_em
 * @property string $medida
 * @property string|null $unidade
 * @property string|null $inicial
 * @property CarbonInterface|null $inicial_em
 */
#[Table('ac_queixas')]
class Queixa extends Model
{
    use BelongsToTenant, HasUlids;

    public $timestamps = false;

    /** Tudo que entra vem das ações da API, que validam antes. */
    protected $guarded = ['tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['ativa' => 'boolean', 'criada_em' => 'datetime', 'inicial_em' => 'date'];
    }
}
