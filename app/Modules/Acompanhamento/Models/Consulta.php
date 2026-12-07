<?php

namespace App\Modules\Acompanhamento\Models;

use App\Core\Tenancy\BelongsToTenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Consulta registrada na ficha da paciente (a da agenda da Operação é outra coisa: op_consultas).
 * Cópia do Acompanhamento (ADR 0013); legado: nutri_consultas. A Nova consulta (AC05) é quem grava.
 *
 * @property string $id
 * @property string $paciente_id
 * @property string|null $acompanhamento_id
 * @property CarbonInterface $data
 * @property string|null $resumo_paciente
 * @property string|null $prescricao_path
 * @property string|null $criado_por
 */
#[Table('ac_consultas')]
class Consulta extends Model
{
    use BelongsToTenant, HasUlids;

    public $timestamps = false;

    /** Tudo que entra vem das ações da API, que validam antes. */
    protected $guarded = ['tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['data' => 'date'];
    }
}
