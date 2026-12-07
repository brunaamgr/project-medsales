<?php

namespace App\Modules\Acompanhamento\Models;

use App\Core\Tenancy\BelongsToTenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * O que sai no PDF da receita (uma linha por cliente). Cópia do Acompanhamento (ADR 0013);
 * legado: nutri_receituario. `modelo_caminho` é só o nome do arquivo na pasta do cliente.
 *
 * @property string $id
 * @property string $nome
 * @property string|null $registro
 * @property string|null $especialidade
 * @property string|null $telefone
 * @property string|null $email
 * @property string|null $instagram
 * @property string|null $endereco
 * @property string|null $modelo_caminho
 * @property int $margem_topo
 * @property int $margem_base
 * @property CarbonInterface|null $atualizado_em
 * @property string|null $atualizado_por
 */
#[Table('ac_receituarios')]
class Receituario extends Model
{
    use BelongsToTenant, HasUlids;

    public $timestamps = false;

    /** Tudo que entra vem das ações da API, que validam antes. */
    protected $guarded = ['tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['margem_topo' => 'integer', 'margem_base' => 'integer', 'atualizado_em' => 'datetime'];
    }
}
