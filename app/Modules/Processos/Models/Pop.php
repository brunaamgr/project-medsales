<?php

namespace App\Modules\Processos\Models;

use App\Core\Tenancy\BelongsToTenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Procedimento da clínica (ADR 0021). Legado: pops.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $codigo
 * @property string $titulo
 * @property string $categoria
 * @property string $resumo
 * @property list<string> $passos
 * @property string $observacoes
 * @property list<string> $responsaveis
 * @property string $status
 * @property string $criado_por
 * @property CarbonInterface|null $criado_em
 */
#[Table('processos_pops')]
class Pop extends Model
{
    use BelongsToTenant;

    public const APROVADO = 'aprovado';

    public const PENDENTE = 'pendente';

    public $timestamps = false;

    protected $guarded = ['tenant_id'];

    /** @return array<string, mixed> no formato da tela */
    public function paraTela(): array
    {
        return [
            'id' => $this->codigo, 'titulo' => $this->titulo, 'categoria' => $this->categoria, 'resumo' => $this->resumo,
            'passos' => $this->passos, 'observacoes' => $this->observacoes, 'responsaveis' => $this->responsaveis,
            'status' => $this->status, 'criadoPor' => $this->criado_por, 'criadoEm' => $this->criado_em?->toIso8601String(),
        ];
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['passos' => 'array', 'responsaveis' => 'array', 'criado_em' => 'datetime'];
    }
}
