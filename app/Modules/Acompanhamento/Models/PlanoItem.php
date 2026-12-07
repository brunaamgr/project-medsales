<?php

namespace App\Modules\Acompanhamento\Models;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Rotina ou aba do plano de um atendimento.
 * Cópia do Acompanhamento (ADR 0013); legado: nutri_plano_itens.
 *
 * @property string $id
 * @property string $paciente_id
 * @property string $acompanhamento_id
 * @property string $tipo
 * @property string|null $aba_id
 * @property string|null $categoria
 * @property string|null $titulo
 * @property string|null $detalhe
 * @property string $frequencia
 * @property int|null $vezes_semana
 * @property string|null $horario
 * @property bool $ativo
 * @property int|null $ordem
 * @property string $duracao
 * @property string|null $plano_id
 * @property string|null $consulta_id
 */
#[Table('ac_plano_itens')]
class PlanoItem extends Model
{
    use BelongsToTenant, HasUlids;

    public $timestamps = false;

    /** Tudo que entra vem das ações da API, que validam antes. */
    protected $guarded = ['tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['ativo' => 'boolean', 'vezes_semana' => 'integer'];
    }
}
