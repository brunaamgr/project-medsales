<?php

namespace App\Modules\Acompanhamento\Models;

use App\Core\Tenancy\BelongsToTenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Paciente do Acompanhamento. O cadastro é separado do da Operação e liga por nome ou e-mail, como no legado.
 * Cópia do Acompanhamento (ADR 0013); legado: nutri_pacientes.
 *
 * @property string $id
 * @property int $tenant_id
 * @property string $nome
 * @property string $email
 * @property string $email_hash
 * @property string|null $whatsapp
 * @property string|null $nascimento
 * @property int|null $user_id
 * @property bool $arquivada
 * @property bool $app_liberado
 * @property CarbonInterface|null $criado_em
 */
#[Table('ac_pacientes')]
class Paciente extends Model
{
    use BelongsToTenant, HasUlids;

    public $timestamps = false;

    /** Tudo que entra vem das ações da API, que validam antes. */
    protected $guarded = ['tenant_id'];

    /** Índice cego do e-mail (HMAC com a chave do app): acha e não deixa repetir sem guardar o e-mail aberto. */
    public static function hashDoEmail(string $email): string
    {
        return hash_hmac('sha256', mb_strtolower(trim($email)), config()->string('app.key'));
    }

    protected static function booted(): void
    {
        static::saving(function (Paciente $p): void {
            if ($p->isDirty('email')) {
                $p->email_hash = self::hashDoEmail($p->email);
            }
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['email' => 'encrypted', 'whatsapp' => 'encrypted', 'nascimento' => 'encrypted', 'arquivada' => 'boolean', 'app_liberado' => 'boolean', 'criado_em' => 'datetime'];
    }
}
