<?php

namespace App\Modules\Acompanhamento\Models;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Tipo de acompanhamento (catálogo da clínica).
 * Cópia do Acompanhamento (ADR 0013); legado: nutri_tipos_acompanhamento.
 *
 * @property string $id
 * @property string $nome
 * @property bool $arquivado
 * @property int|null $ordem
 */
#[Table('ac_tipos_acompanhamento')]
class TipoAcompanhamento extends Model
{
    use BelongsToTenant, HasUlids;

    public $timestamps = false;

    /** Tudo que entra vem das ações da API, que validam antes. */
    protected $guarded = ['tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['arquivado' => 'boolean'];
    }
}
