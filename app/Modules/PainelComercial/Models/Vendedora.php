<?php

namespace App\Modules\PainelComercial\Models;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Vendedora que recebe bonificação. O nome é o da consultora nas vendas da Operação. A lista vale para todos os meses.
 * Com um usuário da Equipe ligado, essa pessoa abre o painel individual dela, e só o dela.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $nome
 * @property int|null $user_id
 * @property int $ordem
 */
#[Table('painelcomercial_vendedoras')]
class Vendedora extends Model
{
    use BelongsToTenant;

    protected $guarded = ['tenant_id'];

    /** A pessoa logada é uma das vendedoras: decide se o menu mostra o painel individual. */
    public static function ehDe(int $userId): bool
    {
        return self::query()->where('user_id', $userId)->exists();
    }

    /** @return list<string> */
    public static function nomes(): array
    {
        return array_values(self::query()->orderBy('ordem')->orderBy('id')->get()->map(fn (self $v): string => $v->nome)->all());
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['user_id' => 'integer', 'ordem' => 'integer'];
    }
}
