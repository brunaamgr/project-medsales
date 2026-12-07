<?php

namespace App\Modules\PreAnamnese\Models;

use App\Core\Tenancy\BelongsToTenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Anexo enviado no formulário público (ADR 0014). Legado: objeto do bucket preconsulta-arquivos.
 * Sobe antes do envio, com o código do envio; só vira da resposta quando ela é enviada.
 *
 * @property string $id
 * @property int $tenant_id
 * @property string $envio
 * @property string|null $resposta_id
 * @property string $categoria
 * @property string $nome
 * @property string $tipo
 * @property int $tamanho
 * @property string $caminho
 * @property CarbonInterface|null $criado_em
 */
#[Table('op_preanamnese_arquivos')]
class Arquivo extends Model
{
    use BelongsToTenant, HasUlids;

    public $timestamps = false;

    protected $guarded = ['tenant_id'];

    /** @return array{categoria: string, nome: string, path: string, tamanho: int, tipo: string} o item gravado em respostas, como no legado */
    public function item(): array
    {
        return ['categoria' => $this->categoria, 'nome' => $this->nome, 'path' => $this->id, 'tamanho' => $this->tamanho, 'tipo' => $this->tipo];
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['tamanho' => 'integer', 'criado_em' => 'datetime'];
    }
}
