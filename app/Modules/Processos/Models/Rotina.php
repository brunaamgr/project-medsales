<?php

namespace App\Modules\Processos\Models;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Lista de tarefas de uma pessoa da equipe (ADR 0021). Legado: rotinas.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $codigo
 * @property string $pessoa
 * @property string $cargo
 * @property list<array{texto: string, frequencia: string, categoria?: string}> $itens
 */
#[Table('processos_rotinas')]
class Rotina extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $guarded = ['tenant_id'];

    /** @return array<string, mixed> no formato da tela */
    public function paraTela(): array
    {
        return ['id' => $this->codigo, 'pessoa' => $this->pessoa, 'cargo' => $this->cargo, 'itens' => $this->itens];
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['itens' => 'array'];
    }
}
