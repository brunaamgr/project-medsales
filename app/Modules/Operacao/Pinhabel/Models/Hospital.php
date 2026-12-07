<?php

namespace App\Modules\Operacao\Pinhabel\Models;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Hospital da Operação da Pinhabel (legado: hospitais, com endereço para o convite da cirurgia).
 *
 * @property int $id
 * @property string $nome
 * @property string|null $endereco
 */
#[Table('pin_hospitais')]
#[Fillable(['nome', 'endereco'])]
class Hospital extends Model
{
    use BelongsToTenant;
}
