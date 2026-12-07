<?php

namespace App\Modules\Acompanhamento\Models;

use App\Core\Tenancy\BelongsToTenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Exame enviado pela paciente ou pela equipe.
 * Cópia do Acompanhamento (ADR 0013); legado: nutri_exames.
 *
 * @property string $id
 * @property string $paciente_id
 * @property string $arquivo_path
 * @property string $tipo
 * @property string $enviado_por
 * @property string|null $titulo
 * @property string|null $laboratorio
 * @property CarbonInterface|null $data_coleta
 * @property string $status
 * @property string|null $erro_leitura
 * @property string|null $resumo_leitura
 * @property string|null $obs_gerais
 * @property CarbonInterface|null $analisado_em
 * @property string|null $analisado_por
 * @property CarbonInterface|null $visto_em
 * @property CarbonInterface|null $criado_em
 */
#[Table('ac_exames')]
class Exame extends Model
{
    use BelongsToTenant, HasUlids;

    public $timestamps = false;

    /** Tudo que entra vem das ações da API, que validam antes. */
    protected $guarded = ['tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['data_coleta' => 'date', 'analisado_em' => 'datetime', 'visto_em' => 'datetime', 'criado_em' => 'datetime'];
    }
}
