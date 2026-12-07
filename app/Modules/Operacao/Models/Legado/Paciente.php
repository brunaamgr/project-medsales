<?php

namespace App\Modules\Operacao\Models\Legado;

use App\Core\Tenancy\BelongsToTenant;
use App\Shared\Support\Cpf;
use App\Shared\Support\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Paciente da cópia da Operação (legado: cadastro_pacientes). Dados pessoais criptografados;
 * nome_busca (sem acento) e cpf_hash (índice cego) só para achar a mesma paciente.
 *
 * @property int $id
 * @property string $public_id
 * @property string $codigo
 * @property string $nome
 * @property string $nome_busca
 * @property string|null $email
 * @property string|null $celular
 * @property string|null $cpf
 * @property string|null $cpf_hash
 * @property bool $cadastro_finalizado
 */
#[Table('op_pacientes')]
#[Fillable(['codigo', 'nome', 'email', 'nascimento', 'genero', 'celular', 'cpf', 'rg', 'cep', 'endereco', 'numero', 'complemento', 'bairro', 'cidade_uf', 'convenio', 'cadastro_finalizado'])]
class Paciente extends Model
{
    use BelongsToTenant, HasPublicId;

    public static function normalizarNome(string $nome): string
    {
        return trim((string) preg_replace('/\s+/', ' ', Str::lower(Str::ascii($nome))));
    }

    protected static function booted(): void
    {
        static::saving(function (Paciente $p): void {
            $p->nome_busca = self::normalizarNome($p->nome);
            $cpf = Cpf::digits((string) $p->cpf);
            $p->cpf_hash = $cpf === '' ? null : Cpf::hash($cpf);
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        $cifrados = array_fill_keys(['email', 'nascimento', 'celular', 'cpf', 'rg', 'cep', 'endereco', 'numero', 'complemento', 'bairro'], 'encrypted');

        return $cifrados + ['cadastro_finalizado' => 'boolean'];
    }
}
