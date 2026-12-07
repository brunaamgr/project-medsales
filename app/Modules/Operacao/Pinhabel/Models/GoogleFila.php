<?php

namespace App\Modules\Operacao\Pinhabel\Models;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Envio para o Google Agenda da Pinhabel que ainda falta: "criar" e "mover" (agenda_id; os dados
 * saem do agendamento na hora do envio) ou "excluir" (event_id).
 *
 * @property int $id
 * @property string $op
 * @property int|null $agenda_id
 * @property string|null $event_id
 * @property string|null $emails
 * @property int $tentativas
 * @property string|null $ultimo_erro
 */
#[Table('pin_google_fila')]
#[Fillable(['op', 'agenda_id', 'event_id', 'emails', 'tentativas', 'ultimo_erro'])]
class GoogleFila extends Model
{
    use BelongsToTenant;

    /** Depois disso para de tentar (fica na fila, visível para a plataforma). */
    public const MAX_TENTATIVAS = 30;
}
