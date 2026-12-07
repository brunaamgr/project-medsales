<?php

namespace App\Modules\Acompanhamento\Models;

use App\Core\Tenancy\BelongsToTenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Resposta de uma aba do formulário (chave: atend_formulario_id + aba_id + periodo + registro).
 * Cópia do Acompanhamento (ADR 0013); legado: nutri_respostas_abas.
 *
 * @property string $atend_formulario_id
 * @property string $aba_id
 * @property CarbonInterface $periodo
 * @property int $registro
 * @property string $paciente_id
 * @property string $versao_id
 * @property array<string, mixed> $respostas
 * @property CarbonInterface|null $enviada_em
 */
#[Table('ac_respostas_abas')]
class RespostaAba extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    /** Tudo que entra vem das ações da API, que validam antes. */
    protected $guarded = ['tenant_id'];

    /** Chave composta no banco; o Eloquent só lê por aqui (a escrita usa where nas colunas da chave). */
    protected $primaryKey = 'atend_formulario_id';

    public $incrementing = false;

    protected $keyType = 'string';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['periodo' => 'date', 'respostas' => 'array', 'enviada_em' => 'datetime'];
    }
}
