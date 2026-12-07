<?php

namespace App\Modules\Acompanhamento\Models;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Modelo da doutora: anamnese (uso 'anamnese') ou tipo de consulta (uso 'consulta'), com as
 * versões. Cópia do Acompanhamento (ADR 0013); legado: nutri_anamneses (SQL 09 e 18).
 *
 * @property string $id
 * @property string $nome
 * @property bool $arquivado
 * @property int|null $ordem
 * @property string $uso
 */
#[Table('ac_anamneses')]
class Anamnese extends Model
{
    use BelongsToTenant, HasUlids;

    public const USOS = ['anamnese', 'consulta'];

    public $timestamps = false;

    /** Tudo que entra vem das ações da API, que validam antes. */
    protected $guarded = ['tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['arquivado' => 'boolean', 'ordem' => 'integer'];
    }

    /** @return HasMany<AnamneseVersao, $this> */
    public function versoes(): HasMany
    {
        return $this->hasMany(AnamneseVersao::class, 'anamnese_id');
    }
}
