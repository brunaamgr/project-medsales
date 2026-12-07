<?php

namespace App\Modules\Operacao\Pinhabel\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Shared\Support\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Leitura de temperatura da geladeira dos injetáveis (legado: temperaturas).
 *
 * @property int $id
 * @property string $public_id
 * @property string $local
 * @property string $temperatura
 * @property string $faixa_min
 * @property string $faixa_max
 * @property bool $dentro_faixa
 * @property Carbon $data
 * @property string|null $hora
 * @property string|null $operador
 * @property string|null $observacoes
 */
#[Table('pin_temperaturas')]
#[Fillable(['local', 'temperatura', 'faixa_min', 'faixa_max', 'dentro_faixa', 'data', 'hora', 'operador', 'observacoes'])]
class Temperatura extends Model
{
    use BelongsToTenant, HasPublicId;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'data' => 'date',
            'temperatura' => 'decimal:2',
            'faixa_min' => 'decimal:2',
            'faixa_max' => 'decimal:2',
            'dentro_faixa' => 'boolean',
        ];
    }
}
