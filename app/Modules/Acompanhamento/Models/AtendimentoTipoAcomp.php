<?php

namespace App\Modules\Acompanhamento\Models;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Tipos de acompanhamento marcados num atendimento (chave: acompanhamento_id + tipo_id).
 * Cópia do Acompanhamento (ADR 0013); legado: nutri_atendimento_tipos_acomp.
 *
 * @property string $acompanhamento_id
 * @property string $tipo_id
 * @property string $paciente_id
 */
#[Table('ac_atendimento_tipos_acomp')]
class AtendimentoTipoAcomp extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    /** Tudo que entra vem das ações da API, que validam antes. */
    protected $guarded = ['tenant_id'];

    /** Chave composta no banco; o Eloquent só lê por aqui (a escrita usa where nas colunas da chave). */
    protected $primaryKey = 'acompanhamento_id';

    public $incrementing = false;

    protected $keyType = 'string';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [];
    }
}
