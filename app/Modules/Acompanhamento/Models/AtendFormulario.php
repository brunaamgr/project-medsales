<?php

namespace App\Modules\Acompanhamento\Models;

use App\Core\Tenancy\BelongsToTenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Foto do formulário da paciente num atendimento.
 * Cópia do Acompanhamento (ADR 0013); legado: nutri_atend_formularios.
 *
 * @property string $id
 * @property string $acompanhamento_id
 * @property string $paciente_id
 * @property string $versao_id
 * @property array<string, mixed> $form
 * @property CarbonInterface $desde
 * @property CarbonInterface|null $ate
 */
#[Table('ac_atend_formularios')]
class AtendFormulario extends Model
{
    use BelongsToTenant, HasUlids;

    public $timestamps = false;

    /** Tudo que entra vem das ações da API, que validam antes. */
    protected $guarded = ['tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['form' => 'array', 'desde' => 'date', 'ate' => 'date'];
    }
}
