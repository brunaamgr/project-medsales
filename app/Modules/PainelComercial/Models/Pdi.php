<?php

namespace App\Modules\PainelComercial\Models;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Plano de desenvolvimento de uma vendedora. A gestão escreve os pontos e as tarefas; a vendedora só marca a tarefa
 * como feita e escreve o resultado. A revisão conta só as gravações da gestão.
 *
 * @phpstan-type Tarefa array{id: string, descricao: string, feito: bool, resultado: string}
 * @phpstan-type Ponto array{id: string, titulo: string, tarefas: list<Tarefa>}
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $vendedora_id
 * @property list<Ponto> $pontos
 * @property int $revisao
 */
#[Table('painelcomercial_pdis')]
class Pdi extends Model
{
    use BelongsToTenant;

    protected $guarded = ['tenant_id'];

    /**
     * O texto vem da gestão; o que a vendedora marcou e escreveu continua o que está gravado.
     *
     * @param  array<array-key, mixed>  $novos
     * @param  list<Ponto>  $gravados
     * @return list<Ponto>
     */
    public static function juntar(array $novos, array $gravados): array
    {
        $feitas = [];
        foreach ($gravados as $ponto) {
            foreach ($ponto['tarefas'] as $tarefa) {
                $feitas[$tarefa['id']] = $tarefa;
            }
        }
        $usados = [];
        $id = function (mixed $id) use (&$usados): string {
            $id = is_string($id) && preg_match('/^[a-z0-9]{8}$/', $id) === 1 && ! isset($usados[$id]) ? $id : Str::lower(Str::random(8));
            $usados[$id] = true;

            return $id;
        };
        $pontos = [];
        foreach ($novos as $ponto) {
            $tarefas = [];
            foreach ($ponto['tarefas'] ?? [] as $tarefa) {
                $chave = $id($tarefa['id'] ?? null);
                $tarefas[] = [
                    'id' => $chave, 'descricao' => trim((string) ($tarefa['descricao'] ?? '')),
                    'feito' => $feitas[$chave]['feito'] ?? false, 'resultado' => $feitas[$chave]['resultado'] ?? '',
                ];
            }
            $pontos[] = ['id' => $id($ponto['id'] ?? null), 'titulo' => trim((string) ($ponto['titulo'] ?? '')), 'tarefas' => $tarefas];
        }

        return $pontos;
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['pontos' => 'encrypted:array', 'vendedora_id' => 'integer', 'revisao' => 'integer'];
    }
}
