<?php

namespace App\Modules\Processos\Http\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Permissions\AccessResolver;
use App\Core\Users\Models\User;
use App\Modules\Operacao\Http\Controllers\Concerns;
use App\Modules\Operacao\Legado\AcaoRecusada;
use App\Modules\Processos\Models\Check;
use App\Modules\Processos\Models\Etapa;
use App\Modules\Processos\Models\Pop;
use App\Modules\Processos\Models\Rotina;
use App\Shared\Legado\Campos;
use App\Shared\Legado\PaginaCopiada;
use App\Shared\Support\LocalTime;
use App\Shared\Support\Transaction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Processos e Rotinas (ADR 0021), cópia do poperotinas. A API segue o contrato do legado (/api/store): a leitura
 * por "tipo" e a gravação por "tipo" e "acao". Editar pede processos.painel.manage, que substitui a senha do gestor.
 */
final readonly class ProcessosController
{
    use Concerns;

    private const PASTA = __DIR__.'/../../Paginas/';

    private const CORES = ['--accent' => 'cor', '--accent-dark' => 'escura', '--accent-light' => 'clara', '--accent-royal' => 'clara', '--accent-soft' => 'suave', '--accent-border' => 'borda'];

    private const FASES = ['captacao', 'avaliacao', 'cirurgia', 'acompanhamento'];

    private const FREQUENCIAS = ['diaria', 'semanal', 'mensal', 'permanente'];

    public function __construct(private AccessResolver $access, private AuditLogger $audit, private PaginaCopiada $pagina) {}

    public function pagina(Request $request): Response
    {
        return $this->pagina->servir(self::PASTA.'processos.html', $this->contexto($request), self::CORES);
    }

    /** A aba Rotinas, que a página abre num iframe, como em produção. */
    public function rotinas(Request $request): Response
    {
        return $this->pagina->servir(self::PASTA.'rotinas.html', $this->contexto($request), self::CORES, embutir: true);
    }

    public function listar(Request $request): JsonResponse
    {
        $gestor = $this->edita($this->actor($request));

        return match ($request->query('tipo')) {
            // Sugestão pendente só aparece para quem aprova.
            'pop' => $this->dados(Pop::query()->when(! $gestor, fn ($q) => $q->where('status', Pop::APROVADO))
                ->orderByDesc('criado_em')->orderByDesc('id')->get()->map(fn (Pop $p): array => $p->paraTela())->all()),
            'rotina' => $this->dados(Rotina::query()->orderBy('id')->get()->map(fn (Rotina $r): array => $r->paraTela())->all()),
            'jornada' => $this->dados(Etapa::query()->orderBy('ordem')->orderBy('id')->get()->map(fn (Etapa $e): array => $e->paraTela())->all()),
            'check' => $this->dados($this->checks($request)),
            default => response()->json(['ok' => false, 'erro' => 'Tipo inválido.'], 422),
        };
    }

    public function gravar(Request $request): JsonResponse
    {
        $user = $this->actor($request);
        $dados = Campos::de($request->input('dados'));
        $tipo = $request->input('tipo');
        $acao = $request->input('acao');

        try {
            match (true) {
                $tipo === 'pop' && $acao === 'salvar' => $this->salvarPop($user, $dados),
                $tipo === 'pop' && $acao === 'excluir' => $this->excluir($user, Pop::class, $dados, 'processos.pop.excluido'),
                $tipo === 'rotina' && $acao === 'salvar' => $this->salvarRotina($user, $dados),
                $tipo === 'rotina' && $acao === 'excluir' => $this->excluir($user, Rotina::class, $dados, 'processos.rotina.excluida'),
                $tipo === 'jornada' && $acao === 'salvarTodos' => $this->salvarJornada($user, $request->input('dados')),
                $tipo === 'check' && $acao === 'marcar' => $this->marcar($user, $dados),
                $tipo === 'check' && $acao === 'desmarcar' => $this->desmarcar($dados),
                default => throw new AcaoRecusada('Pedido inválido.'),
            };
        } catch (AcaoRecusada $e) {
            return response()->json(['ok' => false, 'erro' => $e->getMessage()], $e->status);
        }

        return response()->json(['ok' => true]);
    }

    /** @return array<string, mixed> */
    private function contexto(Request $request): array
    {
        return [
            'apiUrl' => route('processos.api', absolute: false),
            'rotinasUrl' => route('processos.rotinas', absolute: false),
            'podeEditar' => $this->edita($this->actor($request)),
        ];
    }

    private function edita(User $user): bool
    {
        return $this->access->allows($user, 'processos.painel.manage');
    }

    private function exigirEdicao(User $user): void
    {
        if (! $this->edita($user)) {
            throw new AcaoRecusada('Você não tem permissão para editar.', 403);
        }
    }

    /** @param array<array-key, mixed> $dados */
    private function dados(array $dados): JsonResponse
    {
        return response()->json(['ok' => true, 'dados' => array_values($dados)]);
    }

    /** @return list<array<string, mixed>> os checks de hoje ou o histórico do período */
    private function checks(Request $request): array
    {
        $hoje = LocalTime::format(now(), 'Y-m-d');
        $query = Check::query();
        if ($request->query('historico') === '1') {
            $dias = (int) $request->query('dias');
            $dias = in_array($dias, [1, 7, 30], true) ? $dias : 1;
            $query->whereBetween('data', [LocalTime::format(now()->subDays($dias - 1), 'Y-m-d'), $hoje]);
        } else {
            $query->where('data', $hoje);
        }

        return $query->orderByDesc('feito_em')->orderByDesc('id')->get()->map(fn (Check $c): array => [
            'rotina_id' => $c->rotina_codigo, 'pessoa' => $c->pessoa, 'item_texto' => $c->item_texto,
            'data' => substr($c->data, 0, 10), 'feito_em' => $c->feito_em?->toIso8601String(),
        ])->values()->all();
    }

    /** Quem edita publica direto; quem só consulta cria uma sugestão, que espera aprovação. */
    private function salvarPop(User $user, Campos $dados): void
    {
        [$codigo, $titulo] = [$dados->codigo('id'), $dados->texto('titulo', 200)];
        if ($codigo === '' || $titulo === '') {
            throw new AcaoRecusada('Informe o título.');
        }
        $gestor = $this->edita($user);

        Transaction::run(function () use ($user, $dados, $codigo, $titulo, $gestor): void {
            $pop = Pop::query()->where('codigo', $codigo)->lockForUpdate()->first();
            if ($pop !== null && ! $gestor) {
                throw new AcaoRecusada('Você não tem permissão para editar.', 403);
            }
            $novo = $pop === null;
            $pop ??= new Pop(['codigo' => $codigo, 'criado_por' => $gestor ? 'gestão' : $user->name, 'criado_em' => now()]);
            $antes = $novo ? null : ['status' => $pop->status];
            $pop->fill([
                'titulo' => $titulo,
                'categoria' => $dados->codigo('categoria') === '' ? 'geral' : mb_substr($dados->codigo('categoria'), 0, 40),
                'resumo' => $dados->texto('resumo', 2000),
                'passos' => $dados->textos('passos', 3000),
                'observacoes' => $dados->texto('observacoes', 5000),
                'responsaveis' => $dados->textos('responsaveis', 100, 50),
                'status' => $gestor && $dados->texto('status', 20) !== Pop::PENDENTE ? Pop::APROVADO : Pop::PENDENTE,
            ])->save();
            $this->audit->record($novo ? 'processos.pop.criado' : 'processos.pop.alterado', $pop, $antes, ['status' => $pop->status]);
        });
    }

    private function salvarRotina(User $user, Campos $dados): void
    {
        $this->exigirEdicao($user);
        [$codigo, $pessoa] = [$dados->codigo('id'), $dados->texto('pessoa', 150)];
        if ($codigo === '' || $pessoa === '') {
            throw new AcaoRecusada('Informe o nome da pessoa.');
        }
        $itens = [];
        foreach (array_slice($dados->lista('itens'), 0, 300) as $item) {
            $campos = Campos::de($item);
            $texto = $campos->texto('texto', 500);
            if ($texto === '') {
                continue;
            }
            $frequencia = $campos->texto('frequencia', 20);
            $linha = ['texto' => $texto, 'frequencia' => in_array($frequencia, self::FREQUENCIAS, true) ? $frequencia : 'diaria'];
            if ($campos->texto('categoria', 100) !== '') {
                $linha['categoria'] = $campos->texto('categoria', 100);
            }
            $itens[] = $linha;
        }

        Transaction::run(function () use ($codigo, $pessoa, $dados, $itens): void {
            $rotina = Rotina::query()->updateOrCreate(['codigo' => $codigo], ['pessoa' => $pessoa, 'cargo' => $dados->texto('cargo', 150), 'itens' => $itens]);
            $this->audit->record($rotina->wasRecentlyCreated ? 'processos.rotina.criada' : 'processos.rotina.alterada', $rotina, null, ['itens' => count($itens)]);
        });
    }

    /** A tela manda a jornada inteira, na ordem: o que não veio foi excluído. */
    private function salvarJornada(User $user, mixed $etapas): void
    {
        $this->exigirEdicao($user);
        if (! is_array($etapas) || count($etapas) > 200) {
            throw new AcaoRecusada('Pedido inválido.');
        }
        $linhas = [];
        foreach (array_values($etapas) as $ordem => $etapa) {
            $campos = Campos::de($etapa);
            [$codigo, $titulo] = [$campos->codigo('id'), $campos->texto('titulo', 200)];
            if ($codigo === '' || $titulo === '' || isset($linhas[$codigo])) {
                throw new AcaoRecusada('Informe o título da etapa.');
            }
            $fase = $campos->texto('fase', 40);
            $linhas[$codigo] = [
                'ordem' => $ordem + 1,
                'fase' => in_array($fase, self::FASES, true) ? $fase : self::FASES[0],
                'titulo' => $titulo,
                'responsavel' => $campos->texto('responsavel', 200),
                'quando' => $campos->texto('quando', 2000),
                'acoes' => $campos->textos('acoes', 3000),
                'observacoes' => $campos->texto('observacoes', 5000),
                'ferramentas' => $campos->textos('ferramentas', 200, 50),
            ];
        }

        Transaction::run(function () use ($linhas): void {
            $antes = Etapa::query()->lockForUpdate()->count();
            Etapa::query()->whereNotIn('codigo', array_map(strval(...), array_keys($linhas)))->delete();
            foreach ($linhas as $codigo => $linha) {
                Etapa::query()->updateOrCreate(['codigo' => (string) $codigo], $linha);
            }
            $this->audit->record('processos.jornada.salva', null, ['etapas' => $antes], ['etapas' => count($linhas)]);
        });
    }

    /** @param class-string<Pop>|class-string<Rotina> $model */
    private function excluir(User $user, string $model, Campos $dados, string $acao): void
    {
        $this->exigirEdicao($user);
        $registro = $model::query()->where('codigo', $dados->codigo('id'))->first() ?? throw new AcaoRecusada('Registro não encontrado.', 404);
        Transaction::run(function () use ($registro, $acao): void {
            $registro->delete();
            $this->audit->record($acao, $registro);
        });
    }

    private function marcar(User $user, Campos $dados): void
    {
        $texto = $dados->texto('itemTexto', 500);
        $rotina = Rotina::query()->where('codigo', $dados->codigo('rotinaId'))->first();
        if ($rotina === null || ! in_array($texto, array_column($rotina->itens, 'texto'), true)) {
            throw new AcaoRecusada('Essa tarefa mudou. Atualize a página.', 404);
        }
        Check::query()->createOrFirst(
            ['rotina_codigo' => $rotina->codigo, 'item_hash' => hash('sha256', $texto), 'data' => LocalTime::format(now(), 'Y-m-d')],
            ['pessoa' => $rotina->pessoa, 'item_texto' => $texto, 'marcado_por' => $user->id, 'feito_em' => now()],
        );
    }

    /** Só desfaz o check de hoje; os dias anteriores são histórico. */
    private function desmarcar(Campos $dados): void
    {
        Check::query()->where('rotina_codigo', $dados->codigo('rotinaId'))->where('item_hash', hash('sha256', $dados->texto('itemTexto', 500)))
            ->where('data', LocalTime::format(now(), 'Y-m-d'))->delete();
    }
}
