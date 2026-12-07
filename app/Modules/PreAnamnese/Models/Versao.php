<?php

namespace App\Modules\PreAnamnese\Models;

use App\Core\Tenancy\BelongsToTenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Uma versão das perguntas da pré-anamnese (ADR 0014). Legado: preconsulta_config.dados, sobrescrita a cada
 * "Salvar"; aqui cada "Salvar" é uma versão nova e a atual é a de maior número.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $numero
 * @property array<string, mixed> $dados
 * @property int|null $criado_por
 * @property CarbonInterface|null $criado_em
 */
#[Table('op_preanamnese_versoes')]
class Versao extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $guarded = ['tenant_id'];

    /** A versão que a paciente vê agora (null: a clínica ainda não salvou perguntas). */
    public static function atual(): ?self
    {
        return self::query()->orderByDesc('numero')->first();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['dados' => 'array', 'criado_em' => 'datetime'];
    }
}
