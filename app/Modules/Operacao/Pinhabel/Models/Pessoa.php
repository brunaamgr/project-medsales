<?php

namespace App\Modules\Operacao\Pinhabel\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Core\Users\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * O que a operadora do legado tinha além do login (que agora é do SaaS):
 * ser consultora (aparece nos filtros) e o painel de Gestão que o card abre.
 *
 * @property int $id
 * @property int $user_id
 * @property bool $consultora
 * @property string|null $url_gestao
 * @property-read User $user
 */
#[Table('pin_pessoas')]
#[Fillable(['user_id', 'consultora', 'url_gestao'])]
class Pessoa extends Model
{
    use BelongsToTenant;

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['consultora' => 'boolean'];
    }
}
