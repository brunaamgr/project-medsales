<?php

namespace App\Modules\Acompanhamento\Models;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Tipo de atendimento (catálogo da clínica): "um dia" (consulta) ou "com período" (acompanhamento).
 * Cópia do Acompanhamento (ADR 0013); legado: nutri_tipos_atendimento.
 *
 * @property string $id
 * @property string $nome
 * @property string $duracao
 * @property bool $arquivado
 * @property int|null $ordem
 */
#[Table('ac_tipos_atendimento')]
class TipoAtendimento extends Model
{
    use BelongsToTenant, HasUlids;

    public const DURACOES = ['um_dia', 'periodo'];

    public $timestamps = false;

    /** Tudo que entra vem das ações da API, que validam antes. */
    protected $guarded = ['tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['arquivado' => 'boolean', 'ordem' => 'integer'];
    }
}
