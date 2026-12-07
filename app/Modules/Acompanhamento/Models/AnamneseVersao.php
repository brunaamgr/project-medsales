<?php

namespace App\Modules\Acompanhamento\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Modules\Acompanhamento\VersaoDeModelo;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Versão de um(a) anamnese ou tipo de consulta: um rascunho por modelo e as publicadas, numeradas 1..n.
 * Cópia do Acompanhamento (ADR 0013); legado: nutri_anamnese_versoes.
 *
 * @property string $id
 * @property string $anamnese_id
 * @property int $numero
 * @property bool $rascunho
 * @property CarbonInterface|null $publicada_em
 * @property array<string, mixed> $form
 */
#[Table('ac_anamnese_versoes')]
class AnamneseVersao extends Model
{
    use BelongsToTenant, HasUlids, VersaoDeModelo;

    public $timestamps = false;

    /** Tudo que entra vem das ações da API, que validam antes. */
    protected $guarded = ['tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['numero' => 'integer', 'rascunho' => 'boolean', 'publicada_em' => 'datetime', 'form' => 'array'];
    }
}
