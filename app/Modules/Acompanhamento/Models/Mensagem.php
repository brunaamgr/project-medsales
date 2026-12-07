<?php

namespace App\Modules\Acompanhamento\Models;

use App\Core\Tenancy\BelongsToTenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Mensagem para as pacientes que a clínica mudou (chave: tenant_id + chave).
 * Cópia do Acompanhamento (ADR 0013); legado: nutri_mensagens.
 *
 * @property string $chave
 * @property bool $ativo
 * @property string|null $titulo
 * @property string|null $corpo
 * @property string|null $horario
 * @property CarbonInterface|null $atualizado_em
 * @property string|null $atualizado_por
 */
#[Table('ac_mensagens')]
class Mensagem extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    /** Tudo que entra vem das ações da API, que validam antes. */
    protected $guarded = ['tenant_id'];

    /** Chave composta no banco; o Eloquent só lê por aqui (a escrita usa where nas colunas da chave). */
    protected $primaryKey = 'chave';

    public $incrementing = false;

    protected $keyType = 'string';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['ativo' => 'boolean', 'atualizado_em' => 'datetime'];
    }
}
