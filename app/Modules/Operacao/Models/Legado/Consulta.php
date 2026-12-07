<?php

namespace App\Modules\Operacao\Models\Legado;

use App\Core\Tenancy\BelongsToTenant;
use App\Modules\Operacao\Legado\GoogleAgenda;
use App\Shared\Support\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Agendamento da cópia da Operação (legado: consultas).
 *
 * @property int $id
 * @property string $public_id
 * @property string $codigo
 * @property string|null $paciente
 * @property string|null $paciente_codigo
 * @property string|null $data_agendamento
 * @property string|null $data_consulta
 * @property string|null $horario
 * @property string|null $horario_fim
 * @property string|null $status
 * @property string|null $tipo_atendimento
 * @property string|null $tipo_consulta
 * @property string|null $valor_consulta
 * @property string|null $reserva
 * @property string|null $nota_fiscal
 * @property string|null $codigo_servico_pai
 * @property string|null $consultora
 * @property string|null $observacao
 * @property string|null $profissional
 */
#[Table('op_consultas')]
#[Fillable([
    'codigo', 'paciente', 'paciente_codigo', 'data_agendamento', 'data_consulta', 'horario', 'horario_fim', 'status',
    'tipo_atendimento', 'tipo_consulta', 'valor_consulta', 'reserva', 'nota_fiscal', 'codigo_servico_pai', 'observacao',
    'profissional', 'consultora', 'operador',
])]
class Consulta extends Model
{
    use BelongsToTenant, HasPublicId;

    /**
     * Agenda do Google (MC11): como os gatilhos do legado, toda consulta nova recebe os e-mails da aba
     * Agenda e vira evento; consulta apagada tira o evento da agenda.
     */
    protected static function booted(): void
    {
        static::creating(function (Consulta $c): void {
            if (($c->getAttribute('convidados') ?? '') === '') {
                $c->setAttribute('convidados', app(GoogleAgenda::class)->convidados());
            }
        });
        static::created(fn (Consulta $c) => app(GoogleAgenda::class)->aoCriar($c));
        static::deleted(fn (Consulta $c) => app(GoogleAgenda::class)->aoApagar($c));
    }
}
