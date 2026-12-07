<?php

namespace App\Modules\Operacao\Pinhabel\Models;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * E-mail convidado nas cirurgias do Google Agenda (legado: emails_agenda).
 *
 * @property int $id
 * @property string|null $nome
 * @property string $email
 * @property bool $ativo
 */
#[Table('pin_emails_agenda')]
#[Fillable(['nome', 'email', 'ativo'])]
class EmailAgenda extends Model
{
    use BelongsToTenant;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['ativo' => 'boolean'];
    }
}
