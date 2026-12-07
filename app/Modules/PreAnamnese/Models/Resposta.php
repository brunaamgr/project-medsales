<?php

namespace App\Modules\PreAnamnese\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Shared\Support\Cpf;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Uma pré-anamnese enviada pela paciente (ADR 0014). Legado: preconsulta_respostas.
 * CPF e respostas cifrados; o CPF é achado pelo índice cego e o nome fica em claro para a busca.
 *
 * @property string $id
 * @property int $tenant_id
 * @property string $nome
 * @property string $nome_busca
 * @property string $cpf
 * @property string $cpf_hash
 * @property array<string, mixed> $respostas
 * @property int|null $versao
 * @property CarbonInterface|null $criado_em
 */
#[Table('op_preanamnese_respostas')]
class Resposta extends Model
{
    use BelongsToTenant, HasUlids;

    public $timestamps = false;

    protected $guarded = ['tenant_id'];

    /** Nome para a busca: minúsculas, sem acento e com um espaço só. */
    public static function normalizar(string $texto): string
    {
        return trim((string) preg_replace('/\s+/', ' ', Str::lower(Str::ascii($texto))));
    }

    protected static function booted(): void
    {
        static::saving(function (Resposta $r): void {
            if ($r->isDirty('nome')) {
                $r->nome_busca = self::normalizar($r->nome);
            }
            if ($r->isDirty('cpf')) {
                $r->cpf_hash = Cpf::hash($r->cpf);
            }
        });
    }

    /** @return HasMany<Arquivo, $this> */
    public function arquivos(): HasMany
    {
        return $this->hasMany(Arquivo::class, 'resposta_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['cpf' => 'encrypted', 'respostas' => 'encrypted:array', 'criado_em' => 'datetime'];
    }
}
