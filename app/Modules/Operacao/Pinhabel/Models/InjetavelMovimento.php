<?php

namespace App\Modules\Operacao\Pinhabel\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Shared\Support\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Movimento do estoque de injetáveis (legado: mounjaro_movimentos): quantidade com sinal.
 *
 * @property int $id
 * @property string $public_id
 * @property string $chave
 * @property string $tipo
 * @property int|null $produto_id
 * @property int|null $lote_id
 * @property string $quantidade
 * @property Carbon $data
 * @property string|null $paciente
 * @property string|null $medico
 * @property string|null $dosagem
 * @property string|null $responsavel
 * @property string|null $observacoes
 */
#[Table('pin_injetaveis_movimentos')]
#[Fillable(['chave', 'tipo', 'produto_id', 'lote_id', 'quantidade', 'data', 'paciente', 'medico', 'dosagem', 'responsavel', 'local_origem', 'local_destino', 'observacoes'])]
class InjetavelMovimento extends Model
{
    use BelongsToTenant, HasPublicId;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'data' => 'date',
            'quantidade' => 'decimal:3',
        ];
    }
}
