<?php

namespace App\Modules\Acompanhamento\Models;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Formulário da paciente (rotinas, eventos e anexos), com as versões. Cópia do Acompanhamento
 * (ADR 0013); legado: nutri_formularios (SQL 09).
 *
 * @property string $id
 * @property string $nome
 * @property bool $arquivado
 * @property int|null $ordem
 */
#[Table('ac_formularios')]
class FormularioPaciente extends Model
{
    use BelongsToTenant, HasUlids;

    public $timestamps = false;

    /** Tudo que entra vem das ações da API, que validam antes. */
    protected $guarded = ['tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['arquivado' => 'boolean', 'ordem' => 'integer'];
    }

    /** @return HasMany<FormularioVersao, $this> */
    public function versoes(): HasMany
    {
        return $this->hasMany(FormularioVersao::class, 'formulario_id');
    }
}
