<?php

namespace App\Modules\Operacao\Pinhabel\Models;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Item de menu suspenso da Operação da Pinhabel (legado: catalogos).
 *
 * @property int $id
 * @property string $tipo
 * @property string $nome
 * @property string|null $valor
 * @property string|null $numeracoes
 */
#[Table('pin_catalogos')]
#[Fillable(['tipo', 'nome', 'valor', 'numeracoes'])]
class Catalogo extends Model
{
    use BelongsToTenant;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['valor' => 'decimal:2'];
    }
}
