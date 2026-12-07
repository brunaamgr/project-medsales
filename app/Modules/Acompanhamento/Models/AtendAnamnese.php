<?php

namespace App\Modules\Acompanhamento\Models;

use App\Core\Tenancy\BelongsToTenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Foto da anamnese da doutora num atendimento, com as respostas (só a equipe lê).
 * Cópia do Acompanhamento (ADR 0013); legado: nutri_atend_anamnese.
 *
 * @property string $acompanhamento_id
 * @property string $paciente_id
 * @property string $versao_id
 * @property array<string, mixed> $form
 * @property array<string, mixed> $respostas
 * @property CarbonInterface|null $atualizado_em
 * @property string|null $atualizado_por
 */
#[Table('ac_atend_anamnese')]
class AtendAnamnese extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    /** Tudo que entra vem das ações da API, que validam antes. */
    protected $guarded = ['tenant_id'];

    protected $primaryKey = 'acompanhamento_id';

    public $incrementing = false;

    protected $keyType = 'string';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['form' => 'array', 'respostas' => 'array', 'atualizado_em' => 'datetime'];
    }
}
