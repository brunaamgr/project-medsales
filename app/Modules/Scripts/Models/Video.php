<?php

namespace App\Modules\Scripts\Models;

use App\Core\Tenancy\BelongsToTenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Vídeo para mandar na conversa (ADR 0021). Legado: scripts_videos.
 *
 * @property string $id
 * @property int $tenant_id
 * @property string $profissional_id
 * @property string|null $tipo_id
 * @property string $assunto
 * @property string $mensagem
 * @property string $link
 * @property string $sugestao_uso
 * @property list<string> $categorias
 * @property CarbonInterface|null $criado_em
 */
#[Table('scripts_videos')]
class Video extends Model
{
    use BelongsToTenant, HasUlids;

    public $timestamps = false;

    protected $guarded = ['tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['categorias' => 'array', 'criado_em' => 'datetime'];
    }
}
