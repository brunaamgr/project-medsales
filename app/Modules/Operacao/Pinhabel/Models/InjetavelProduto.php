<?php

namespace App\Modules\Operacao\Pinhabel\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Shared\Support\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Produto injetável (legado: mounjaro_produtos), código MJ0001 em diante.
 *
 * @property int $id
 * @property string $public_id
 * @property string $codigo
 * @property string $nome
 * @property string $unidade_medida
 * @property string|null $fabricante
 * @property string $unidade
 * @property string $estoque_minimo
 * @property string $status
 */
#[Table('pin_injetaveis_produtos')]
#[Fillable(['codigo', 'nome', 'unidade_medida', 'fabricante', 'unidade', 'estoque_minimo', 'status'])]
class InjetavelProduto extends Model
{
    use BelongsToTenant, HasPublicId;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'estoque_minimo' => 'decimal:3',
        ];
    }
}
