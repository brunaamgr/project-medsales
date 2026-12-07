<?php

namespace App\Modules\Operacao\Models\Legado;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Envio para a agenda do Google que ainda falta: "criar" (consulta_id) ou "excluir" (event_id).
 *
 * @property int $id
 * @property string $op
 * @property int|null $consulta_id
 * @property string|null $event_id
 * @property int $tentativas
 * @property string|null $ultimo_erro
 */
#[Table('op_google_fila')]
#[Fillable(['op', 'consulta_id', 'event_id', 'tentativas', 'ultimo_erro'])]
class GoogleFila extends Model
{
    use BelongsToTenant;

    /** Depois disso para de tentar (fica na fila, visível para a plataforma). */
    public const MAX_TENTATIVAS = 30;
}
