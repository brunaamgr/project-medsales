<?php

namespace App\Modules\Operacao\Pinhabel\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Shared\Support\Cpf;
use App\Shared\Support\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Paciente da Operação da Pinhabel (legado: pacientes). Dados pessoais criptografados;
 * nome_busca (sem acento) e os índices cegos de CPF e telefone só servem para achar repetidos.
 *
 * @property int $id
 * @property string $public_id
 * @property string $codigo
 * @property string $nome_completo
 * @property string $nome_busca
 * @property string|null $cpf
 * @property string|null $telefone
 * @property string|null $telefone_hash
 * @property string|null $convenio
 */
#[Table('pin_pacientes')]
#[Fillable(['codigo', 'nome_completo', 'cpf', 'rg', 'data_nascimento', 'email', 'telefone', 'genero', 'cep', 'endereco', 'numero', 'complemento', 'bairro', 'cidade', 'convenio', 'cadastro_finalizado'])]
class Paciente extends Model
{
    use BelongsToTenant, HasPublicId;

    public static function normalizarNome(string $nome): string
    {
        return trim((string) preg_replace('/\s+/', ' ', Str::lower(Str::ascii($nome))));
    }

    /** Índice cego do telefone (só dígitos): acha o mesmo número sem guardar em claro. */
    public static function hashTelefone(?string $telefone): ?string
    {
        $digitos = (string) preg_replace('/\D/', '', (string) $telefone);

        return $digitos === '' ? null : hash_hmac('sha256', 'tel:'.$digitos, config()->string('app.key'));
    }

    protected static function booted(): void
    {
        static::saving(function (Paciente $p): void {
            $p->nome_busca = self::normalizarNome($p->nome_completo);
            $cpf = Cpf::digits((string) $p->cpf);
            $p->setAttribute('cpf_hash', $cpf === '' ? null : Cpf::hash($cpf));
            $p->telefone_hash = self::hashTelefone($p->telefone);
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return array_fill_keys(['cpf', 'rg', 'data_nascimento', 'email', 'telefone', 'cep', 'endereco', 'numero', 'complemento', 'bairro'], 'encrypted');
    }
}
