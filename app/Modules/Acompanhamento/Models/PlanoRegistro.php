<?php

namespace App\Modules\Acompanhamento\Models;

use App\Core\Tenancy\BelongsToTenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Marcação de uma rotina num período (chave: item_id + periodo).
 * Cópia do Acompanhamento (ADR 0013); legado: nutri_plano_registros.
 *
 * @property string $item_id
 * @property CarbonInterface $periodo
 * @property string $paciente_id
 * @property bool $feito
 * @property CarbonInterface|null $registrado_em
 */
#[Table('ac_plano_registros')]
class PlanoRegistro extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    /** Tudo que entra vem das ações da API, que validam antes. */
    protected $guarded = ['tenant_id'];

    /** Chave composta no banco; o Eloquent só lê por aqui (a escrita usa where nas colunas da chave). */
    protected $primaryKey = 'item_id';

    public $incrementing = false;

    protected $keyType = 'string';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['periodo' => 'date', 'feito' => 'boolean', 'registrado_em' => 'datetime'];
    }
}
