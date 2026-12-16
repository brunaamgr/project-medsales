<?php

namespace App\Modules\Processos\Models;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Etapa da jornada do paciente (ADR 0021). Legado: jornada.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $codigo
 * @property int $ordem
 * @property string $fase
 * @property string $titulo
 * @property string $responsavel
 * @property string $quando
 * @property list<string> $acoes
 * @property string $observacoes
 * @property list<string> $ferramentas
 */
#[Table('processos_jornada')]
class Etapa extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $guarded = ['tenant_id'];

    /** @return array<string, mixed> no formato da tela */
    public function paraTela(): array
    {
        return [
            'id' => $this->codigo, 'fase' => $this->fase, 'titulo' => $this->titulo, 'responsavel' => $this->responsavel,
            'quando' => $this->quando, 'acoes' => $this->acoes, 'observacoes' => $this->observacoes, 'ferramentas' => $this->ferramentas,
        ];
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['ordem' => 'integer', 'acoes' => 'array', 'ferramentas' => 'array'];
    }
}
