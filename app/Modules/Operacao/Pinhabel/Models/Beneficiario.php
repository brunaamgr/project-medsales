<?php

namespace App\Modules\Operacao\Pinhabel\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Shared\Support\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Beneficiário das saídas da Pinhabel (legado: beneficiarios), com a categoria padrão.
 *
 * @property int $id
 * @property string $public_id
 * @property string $nome
 * @property string $nome_busca
 * @property string|null $categoria_padrao
 * @property string|null $subcategoria_padrao
 * @property bool $sem_padrao
 * @property Carbon|null $created_at
 */
#[Table('pin_beneficiarios')]
#[Fillable(['nome', 'nome_busca', 'categoria_padrao', 'subcategoria_padrao', 'sem_padrao'])]
class Beneficiario extends Model
{
    use BelongsToTenant, HasPublicId;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'sem_padrao' => 'boolean',
        ];
    }
}
