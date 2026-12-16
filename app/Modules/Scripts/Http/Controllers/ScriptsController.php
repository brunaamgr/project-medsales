<?php

namespace App\Modules\Scripts\Http\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Permissions\AccessResolver;
use App\Modules\Operacao\Http\Controllers\Concerns;
use App\Modules\Operacao\Legado\AcaoRecusada;
use App\Modules\Scripts\Models\Categoria;
use App\Modules\Scripts\Models\Jornada;
use App\Modules\Scripts\Models\Profissional;
use App\Modules\Scripts\Models\Tipo;
use App\Modules\Scripts\Models\Video;
use App\Shared\Legado\Campos;
use App\Shared\Legado\PaginaCopiada;
use App\Shared\Support\Transaction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Scripts do Comercial (ADR 0021). No legado a tela gravava direto no Supabase; aqui ela faz os mesmos pedidos
 * (listar, criar, alterar e excluir por tabela) a esta API. Só os campos conhecidos de cada tabela são aceitos.
 */
final readonly class ScriptsController
{
    use Concerns;

    private const TABELAS = [
        'scripts_profissionais' => Profissional::class,
        'scripts_categorias' => Categoria::class,
        'scripts_videos' => Video::class,
        'scripts_jornadas' => Jornada::class,
        'scripts_tipos_atendimento' => Tipo::class,
    ];

    public function __construct(private AccessResolver $access, private AuditLogger $audit, private PaginaCopiada $pagina) {}

    public function pagina(Request $request): Response
    {
        return $this->pagina->servir(__DIR__.'/../../Paginas/scripts.html', [
            'apiUrl' => route('scripts.api', absolute: false),
            'podeEditar' => $this->access->allows($this->actor($request), 'scripts.painel.manage'),
        ], ['--gold' => 'cor', '--gold-light' => 'clara', '--gold-dark' => 'escura', '--gold-glow' => 'borda', '--card-bg' => 'suave', '--card-border' => 'borda', '--input-border' => 'borda']);
    }

    public function api(Request $request): JsonResponse
    {
        $tabela = $request->input('tabela');
        $acao = $request->input('acao');
        $model = is_string($tabela) ? (self::TABELAS[$tabela] ?? null) : null;
        if ($model === null) {
            return response()->json(['erro' => 'Pedido inválido.'], 422);
        }

        try {
            if ($acao !== 'listar' && ! $this->access->allows($this->actor($request), 'scripts.painel.manage')) {
                throw new AcaoRecusada('Você não tem permissão para editar.', 403);
            }
            $id = is_string($request->input('id')) ? $request->input('id') : '';
            $campos = Campos::de($request->input('dados'));

            return response()->json(['dados' => match ($acao) {
                'listar' => $this->listar($model),
                'criar' => $this->criar($model, $campos),
                'alterar' => $this->alterar($model, $id, $campos),
                'excluir' => $this->excluir($model, $id),
                default => throw new AcaoRecusada('Pedido inválido.'),
            }]);
        } catch (AcaoRecusada $e) {
            return response()->json(['erro' => $e->getMessage()], $e->status);
        }
    }

    /**
     * @param  class-string<Profissional|Categoria|Video|Jornada|Tipo>  $model
     * @return list<array<string, mixed>>
     */
    private function listar(string $model): array
    {
        $query = $model::query();
        if (in_array($model, [Jornada::class, Tipo::class], true)) {
            $query->orderBy('ordem');
        }

        return $query->orderBy('criado_em')->orderBy('id')->get()->map(fn (Model $m): array => $this->linha($m))->values()->all();
    }

    /**
     * @param  class-string<Profissional|Categoria|Video|Jornada|Tipo>  $model
     * @return array<string, mixed>
     */
    private function criar(string $model, Campos $campos): array
    {
        return Transaction::run(function () use ($model, $campos): array {
            $valores = $this->valores($model, $campos, true);
            if (in_array($model, [Jornada::class, Tipo::class], true)) {
                $valores['ordem'] = (int) $model::query()->max('ordem') + 1;
            }
            $registro = $model::query()->create($valores + ['criado_em' => now()]);
            $this->audit->record('scripts.criado', $registro);

            return $this->linha($registro);
        });
    }

    /**
     * @param  class-string<Profissional|Categoria|Video|Jornada|Tipo>  $model
     * @return array<string, mixed>
     */
    private function alterar(string $model, string $id, Campos $campos): array
    {
        return Transaction::run(function () use ($model, $id, $campos): array {
            $registro = $this->achar($model, $id);
            $registro->fill($this->valores($model, $campos, false));
            $mudou = array_keys($registro->getDirty());
            $registro->save();
            $this->audit->record('scripts.alterado', $registro, null, ['campos' => $mudou]);

            return $this->linha($registro);
        });
    }

    /** @param class-string<Profissional|Categoria|Video|Jornada|Tipo> $model */
    private function excluir(string $model, string $id): null
    {
        return Transaction::run(function () use ($model, $id) {
            $registro = $this->achar($model, $id);
            if ($registro instanceof Tipo) {
                // O que usava o tipo fica "sem tipo"; nada é apagado junto.
                Categoria::query()->where('tipo_id', $registro->id)->update(['tipo_id' => null]);
                Video::query()->where('tipo_id', $registro->id)->update(['tipo_id' => null]);
            }
            $registro->delete();
            $this->audit->record('scripts.excluido', $registro);

            return null;
        });
    }

    /** @param class-string<Profissional|Categoria|Video|Jornada|Tipo> $model */
    private function achar(string $model, string $id): Model
    {
        return $model::query()->whereKey($id)->lockForUpdate()->first() ?? throw new AcaoRecusada('Registro não encontrado. Atualize a página.', 404);
    }

    /**
     * Campos aceitos de cada tabela, já conferidos. Na alteração, só os que vieram no pedido.
     *
     * @param  class-string<Profissional|Categoria|Video|Jornada|Tipo>  $model
     * @return array<string, mixed>
     */
    private function valores(string $model, Campos $campos, bool $novo): array
    {
        $regras = match ($model) {
            Profissional::class => ['nome' => fn () => $this->obrigatorio($campos, 'nome', 80)],
            Tipo::class => ['nome' => fn () => $this->obrigatorio($campos, 'nome', 60)],
            Jornada::class => [
                'nome' => fn () => $this->obrigatorio($campos, 'nome', 80),
                'etapas' => fn () => $this->linhas($campos, 'etapas', ['titulo' => 120, 'descricao' => 3000]),
            ],
            Categoria::class => [
                'profissional_id' => fn () => $this->achar(Profissional::class, $campos->texto('profissional_id', 26))->getKey(),
                'tipo_id' => fn () => $this->tipo($campos),
                'nome' => fn () => $this->obrigatorio($campos, 'nome', 80),
                'objetivo' => fn () => $campos->texto('objetivo', 500),
                'mensagens' => fn () => $this->linhas($campos, 'mensagens', ['texto' => 10000, 'preferencia' => 2000]),
            ],
            Video::class => [
                'profissional_id' => fn () => $this->achar(Profissional::class, $campos->texto('profissional_id', 26))->getKey(),
                'tipo_id' => fn () => $this->tipo($campos),
                'assunto' => fn () => $this->obrigatorio($campos, 'assunto', 120),
                'mensagem' => fn () => $campos->texto('mensagem', 10000),
                'link' => fn () => $this->link($campos),
                'sugestao_uso' => fn () => $campos->texto('sugestao_uso', 3000),
                'categorias' => fn () => $campos->textos('categorias', 80, 50),
            ],
            default => throw new AcaoRecusada('Pedido inválido.'),
        };

        $valores = [];
        foreach ($regras as $campo => $regra) {
            if ($novo || $campos->tem($campo)) {
                $valores[$campo] = $regra();
            }
        }

        return $valores;
    }

    private function obrigatorio(Campos $campos, string $campo, int $max): string
    {
        $texto = $campos->texto($campo, $max);

        return $texto === '' ? throw new AcaoRecusada('Preencha o campo '.$campo.'.') : $texto;
    }

    private function tipo(Campos $campos): ?string
    {
        $id = $campos->texto('tipo_id', 26);

        return $id === '' ? null : (string) $this->achar(Tipo::class, $id)->getKey();
    }

    /** O link vira um <a href> na tela: só http e https. */
    private function link(Campos $campos): string
    {
        $link = $campos->texto('link', 2000);

        return preg_match('#^https?://[^\s]+$#i', $link) === 1 ? $link : throw new AcaoRecusada('O link precisa começar com http:// ou https://.');
    }

    /**
     * Linhas guardadas em JSON (etapas, mensagens): o id criado pela tela e os textos conhecidos.
     *
     * @param  array<string, int>  $textos  campo => tamanho máximo
     * @return list<array<string, string>>
     */
    private function linhas(Campos $campos, string $campo, array $textos): array
    {
        $linhas = [];
        foreach (array_slice($campos->lista($campo), 0, 300) as $item) {
            $origem = Campos::de($item);
            $linha = ['id' => $origem->codigo('id')];
            if ($linha['id'] === '') {
                throw new AcaoRecusada('Pedido inválido.');
            }
            foreach ($textos as $nome => $max) {
                $linha[$nome] = $origem->texto($nome, $max);
            }
            $linhas[] = $linha;
        }

        return $linhas;
    }

    /** @return array<string, mixed> no formato do legado, sem o cliente */
    private function linha(Model $registro): array
    {
        $linha = $registro->attributesToArray();
        unset($linha['tenant_id']);

        return $linha;
    }
}
