<?php

namespace App\Modules\Precificacao\Models;

use App\Core\Tenancy\BelongsToTenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Uma linha de uma tabela da Precificação, no formato da tela (ADR 0021).
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $tabela
 * @property string $chave
 * @property \stdClass $dados
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
#[Table('precificacao_registros')]
class Registro extends Model
{
    use BelongsToTenant;

    /** Tabelas do legado que a tela usa => coluna que identifica a linha. Fora desta lista nada é lido nem gravado. */
    public const TABELAS = [
        'precificacao_estado' => 'id',
        'precificacao_estrutura' => 'id',
        'precificacao_pessoas' => 'id',
        'precificacao_maquinetas' => 'id',
        'precificacao_impostos' => 'id',
        'precificacao_outros_variaveis' => 'id',
        'precificacao_config' => 'chave',
        'precificacao_servicos' => 'id',
        'precificacao_protocolos' => 'id',
        'precificacao_programas' => 'id',
        'precificacao_propostas' => 'id',
        'precificacao_produtos' => 'produto_id',
        self::REVISOES => 'chave',
        'operacao_mounjaro_produtos' => 'id',
        'operacao_medicamento_marcas' => 'id',
        'operacao_medicamentos' => 'id',
        'operacao_produtos_fabricante' => 'id',
        'operacao_medicamento_lotes' => 'id',
        'operacao_medicamento_saidas' => 'id',
        'operacao_suplemento_componentes' => 'id',
        'operacao_suplementos' => 'id',
        'operacao_suplemento_composicao' => 'id',
        'operacao_suplemento_apresentacoes' => 'id',
        'operacao_suplemento_produtos_fabricante' => 'id',
        'operacao_suplemento_lotes' => 'id',
        'operacao_insumos' => 'id',
        'operacao_insumo_apresentacoes' => 'id',
        'operacao_insumo_produtos_fabricante' => 'id',
        'operacao_insumo_lotes' => 'id',
        'operacao_produtos' => 'id',
        'operacao_produto_apresentacoes' => 'id',
        'operacao_produto_fabricantes' => 'id',
    ];

    public const REVISOES = 'precificacao_revisoes';

    /** Excluir a linha leva junto as que apontam para ela (as chaves com "on delete cascade" do legado). */
    public const CASCATA = [
        'operacao_insumos' => ['operacao_insumo_apresentacoes' => 'insumo_id'],
        'operacao_insumo_apresentacoes' => ['operacao_insumo_produtos_fabricante' => 'apresentacao_id'],
        'operacao_insumo_produtos_fabricante' => ['operacao_insumo_lotes' => 'produto_fabricante_id'],
        'operacao_produtos' => ['operacao_produto_apresentacoes' => 'produto_id'],
        'operacao_produto_apresentacoes' => ['operacao_produto_fabricantes' => 'apresentacao_id'],
        'operacao_suplementos' => ['operacao_suplemento_apresentacoes' => 'suplemento_id', 'operacao_suplemento_composicao' => 'suplemento_id'],
        'operacao_suplemento_componentes' => ['operacao_suplemento_apresentacoes' => 'componente_id'],
        'operacao_suplemento_apresentacoes' => ['operacao_suplemento_produtos_fabricante' => 'apresentacao_id', 'operacao_suplemento_composicao' => 'apresentacao_id'],
        'operacao_suplemento_produtos_fabricante' => ['operacao_suplemento_lotes' => 'produto_fabricante_id'],
    ];

    /** Linha em uso não sai (as chaves do legado sem "on delete"). */
    public const EM_USO = [
        'operacao_suplemento_componentes' => ['operacao_suplemento_composicao' => 'componente_id', 'operacao_suplementos' => 'componente_id'],
    ];

    protected $guarded = ['tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['dados' => 'encrypted:object'];
    }
}
