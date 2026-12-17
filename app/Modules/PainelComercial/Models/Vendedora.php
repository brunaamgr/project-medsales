<?php

namespace App\Modules\PainelComercial\Models;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Vendedora que recebe bonificação. O nome é o da consultora nas vendas da Operação. A lista vale para todos os meses.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $nome
 * @property int $ordem
 */
#[Table('painelcomercial_vendedoras')]
class Vendedora extends Model
{
    use BelongsToTenant;

    protected $guarded = ['tenant_id'];

    /** @return list<string> */
    public static function nomes(): array
    {
        return array_values(self::query()->orderBy('ordem')->orderBy('id')->get()->map(fn (self $v): string => $v->nome)->all());
    }
}
