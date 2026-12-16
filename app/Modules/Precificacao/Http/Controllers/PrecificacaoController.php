<?php

namespace App\Modules\Precificacao\Http\Controllers;

use App\Core\Audit\AuditLogger;
use App\Modules\Operacao\Legado\AcaoRecusada;
use App\Modules\Operacao\Pinhabel\Legado\Acoes\Injetaveis;
use App\Modules\Operacao\Pinhabel\Models\InjetavelMovimento;
use App\Modules\Operacao\Pinhabel\Models\InjetavelProduto;
use App\Modules\Precificacao\Models\Registro;
use App\Shared\Legado\PaginaCopiada;
use App\Shared\Support\Transaction;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use stdClass;

/**
 * Precificação (ADR 0021). A conta é toda da tela, como em produção; o servidor guarda cada linha cifrada, no cliente
 * certo. Em produção o navegador falava direto com o banco; aqui public/legado-precificacao/banco.js traz as mesmas
 * chamadas para estas rotas.
 */
final readonly class PrecificacaoController
{
    private const MAX_BYTES = 5_000_000;

    private const MAX_LINHAS = 2000;

    public function __construct(private AuditLogger $audit, private PaginaCopiada $pagina, private Injetaveis $injetaveis) {}

    public function pagina(Request $request): Response
    {
        return $this->pagina->servir(__DIR__.'/../../Paginas/precificacao.html', [
            'registrosUrl' => route('precificacao.pagina', absolute: false).'/registros/',
            'logoUrl' => route('branding.logo', absolute: false),
            'estoqueUrl' => route('precificacao.estoque', absolute: false),
            'usuario' => $request->user()?->name,
            'podeRevisar' => (bool) $request->user()?->can('precificacao.revisao.manage'),
        ], ['--gold' => 'cor', '--gold-light' => 'clara', '--gold-dark' => 'escura', '--side-text-strong' => 'cor', '--input-focus' => 'cor', '--accent' => 'clara', '--accent-soft' => 'suave']);
    }

    public function estoque(): Response
    {
        return $this->pagina->servir(__DIR__.'/../../Paginas/estoque.html', ['dadosUrl' => route('precificacao.estoque.dados', absolute: false)], embutir: true);
    }

    /** Injetáveis da Operação, só leitura: entrada, aplicação e baixa continuam sendo feitas lá. */
    public function dadosDoEstoque(): JsonResponse
    {
        /** @var list<array<string, mixed>> $produtos */
        $produtos = $this->injetaveis->listarProdutosMounjaro([])['itens'];
        /** @var list<array<string, mixed>> $lotes */
        $lotes = $this->injetaveis->listarLotesMounjaro([])['itens'];
        $nomes = InjetavelProduto::query()->pluck('nome', 'id');

        return $this->responder([
            'produtos' => array_map(fn (array $p): array => ['nome' => $p['nome'], 'apresentacao' => $p['unidade_medida'], 'disponivel' => $p['disponivel'], 'estoque_minimo' => $p['estoque_minimo']], $produtos),
            'lotes' => array_map(fn (array $l): array => ['numero_lote' => $l['numero_lote'], 'produto' => $l['produto'], 'dose' => $l['dose'], 'quantidade_disponivel' => $l['quantidade_disponivel'], 'data_validade' => $l['data_validade'], 'situacao' => $l['situacao'], 'fornecedor' => $l['fornecedor']], $lotes),
            'movimentos' => InjetavelMovimento::query()->orderByDesc('data')->orderByDesc('id')->limit(300)->get()->map(fn (InjetavelMovimento $m): array => [
                'data' => $m->data->toDateString(), 'tipo' => $m->tipo, 'produto' => (string) ($nomes[$m->produto_id] ?? ''), 'quantidade' => (float) $m->quantidade,
                'paciente' => (string) $m->paciente, 'observacoes' => (string) $m->observacoes,
            ])->all(),
        ]);
    }

    public function listar(string $tabela): JsonResponse
    {
        $this->conhecida($tabela);

        return $this->responder(['linhas' => $this->linhas($tabela)->map(fn (Registro $r): stdClass => self::comDatas($r))->all()]);
    }

    /**
     * Corpo: acao (inserir, gravar, alterar ou excluir), linhas (inserir e gravar), chaves (alterar e excluir),
     * valores (alterar) e manter (gravar só o que ainda não existe).
     */
    public function gravar(Request $request, string $tabela): JsonResponse
    {
        $coluna = $this->conhecida($tabela);
        abort_if($tabela === Registro::REVISOES && ! $request->user()?->can('precificacao.revisao.manage'), 403);

        try {
            if (strlen($request->getContent()) > self::MAX_BYTES) {
                throw new AcaoRecusada('Os dados passaram do tamanho permitido.', 413);
            }
            // Corpo bruto: input() trocaria {} por [] e texto vazio por nulo.
            $corpo = json_decode($request->getContent());
            $corpo = $corpo instanceof stdClass ? $corpo : throw new AcaoRecusada('Dados inválidos.');
            $quem = (string) $request->user()?->name;

            $linhas = Transaction::run(fn (): array => match ($corpo->acao ?? null) {
                'inserir' => $this->inserir($tabela, $coluna, $this->lista($corpo->linhas ?? null), $quem, falhar: true),
                'gravar' => $this->inserir($tabela, $coluna, $this->lista($corpo->linhas ?? null), $quem, manter: ($corpo->manter ?? false) === true),
                'alterar' => $this->alterar($tabela, $coluna, $this->chaves($corpo->chaves ?? null), $corpo->valores ?? null),
                'excluir' => $this->excluir($tabela, $this->chaves($corpo->chaves ?? null)),
                default => throw new AcaoRecusada('Ação inválida.'),
            });

            return $this->responder(['linhas' => $linhas]);
        } catch (UniqueConstraintViolationException) {
            return response()->json(['ok' => false, 'erro' => 'Este registro já existe (duplicate).'], 409);
        } catch (AcaoRecusada $e) {
            return response()->json(['ok' => false, 'erro' => $e->getMessage()], $e->status);
        }
    }

    /**
     * @param  list<mixed>  $linhas
     * @return list<stdClass>
     */
    private function inserir(string $tabela, string $coluna, array $linhas, string $quem, bool $falhar = false, bool $manter = false): array
    {
        $atuais = $this->linhas($tabela, travar: true)->keyBy('chave');
        $saida = [];
        $novas = [];
        foreach ($linhas as $linha) {
            if (! $linha instanceof stdClass) {
                throw new AcaoRecusada('Dados inválidos.');
            }
            if ($coluna === 'id') {
                $linha->id ??= (string) Str::uuid();
            }
            $chave = $this->chave($linha->{$coluna} ?? null);
            // Quem revisou e quando: o servidor diz, não a tela.
            if ($tabela === Registro::REVISOES) {
                $linha->revisado_por = $quem;
                $linha->revisado_em = now()->toIso8601String();
            }
            $registro = $atuais->get($chave);
            if ($registro !== null && $falhar) {
                throw new AcaoRecusada('Este registro já existe (duplicate).', 409);
            }
            if ($registro !== null && $manter) {
                continue;
            }
            if ($registro === null) {
                // As tabelas com outra chave também têm id, que a tela usa para alterar a linha.
                $linha->id ??= (string) Str::uuid();
                $registro = Registro::query()->create(['tabela' => $tabela, 'chave' => $chave, 'dados' => $linha]);
                $atuais->put($chave, $registro);
                $novas[] = $registro;
            } else {
                $registro->update(['dados' => self::juntar($registro->dados, $linha)]);
            }
            $saida[] = self::comDatas($registro);
        }
        // A tela grava a cada campo: a auditoria guarda o que entrou e o que saiu, nunca os valores.
        if ($novas !== []) {
            $this->audit->record('precificacao.criado', $novas[0], null, ['tabela' => $tabela, 'quantidade' => count($novas)]);
        }

        return $saida;
    }

    /**
     * @param  list<string>  $chaves
     * @return list<stdClass>
     */
    private function alterar(string $tabela, string $coluna, array $chaves, mixed $valores): array
    {
        if (! $valores instanceof stdClass) {
            throw new AcaoRecusada('Dados inválidos.');
        }
        unset($valores->{$coluna}, $valores->id);

        return array_values($this->linhas($tabela, travar: true)->whereIn('chave', $chaves)->map(function (Registro $r) use ($valores): stdClass {
            $r->update(['dados' => self::juntar($r->dados, $valores)]);

            return self::comDatas($r);
        })->all());
    }

    /**
     * @param  list<string>  $chaves
     * @return list<stdClass>
     */
    private function excluir(string $tabela, array $chaves): array
    {
        $alvos = $this->linhas($tabela, travar: true)->whereIn('chave', $chaves);
        if ($alvos->isEmpty()) {
            return [];
        }
        $ids = array_values($alvos->map(fn (Registro $r): string => (string) ($r->dados->id ?? $r->chave))->all());
        foreach (Registro::EM_USO[$tabela] ?? [] as $filha => $campo) {
            if ($this->queApontam($filha, $campo, $ids) !== []) {
                throw new AcaoRecusada('Este item está em uso em outro cadastro e não pode ser excluído.', 409);
            }
        }
        foreach (Registro::CASCATA[$tabela] ?? [] as $filha => $campo) {
            $this->excluir($filha, $this->queApontam($filha, $campo, $ids));
        }
        $primeiro = $alvos->first();
        $alvos->each(fn (Registro $r) => $r->delete());
        $this->audit->record('precificacao.excluido', $primeiro, ['tabela' => $tabela, 'quantidade' => $alvos->count()]);

        return [];
    }

    /**
     * @param  list<string>  $ids
     * @return list<string>
     */
    private function queApontam(string $tabela, string $campo, array $ids): array
    {
        return array_values($this->linhas($tabela)->filter(fn (Registro $r): bool => in_array((string) ($r->dados->{$campo} ?? ''), $ids, true))->map(fn (Registro $r): string => $r->chave)->all());
    }

    /** @return Collection<int, Registro> */
    private function linhas(string $tabela, bool $travar = false): Collection
    {
        $consulta = Registro::query()->where('tabela', $tabela)->orderBy('id');

        return ($travar ? $consulta->lockForUpdate() : $consulta)->get();
    }

    private function conhecida(string $tabela): string
    {
        return Registro::TABELAS[$tabela] ?? abort(404);
    }

    /** @return list<mixed> */
    private function lista(mixed $valor): array
    {
        if (! is_array($valor) || count($valor) > self::MAX_LINHAS) {
            throw new AcaoRecusada('Dados inválidos.');
        }

        return array_values($valor);
    }

    /** @return list<string> */
    private function chaves(mixed $valor): array
    {
        return array_map($this->chave(...), $this->lista($valor));
    }

    private function chave(mixed $valor): string
    {
        $chave = is_string($valor) || is_int($valor) ? (string) $valor : '';
        if ($chave === '' || mb_strlen($chave) > 80) {
            throw new AcaoRecusada('Registro sem identificação.');
        }

        return $chave;
    }

    /** Só troca os campos enviados, como o banco de produção. */
    private static function juntar(stdClass $atual, stdClass $novo): stdClass
    {
        return (object) array_replace((array) $atual, (array) $novo);
    }

    /** As datas que o banco de produção preenchia sozinho e a tela usa para ordenar. */
    private static function comDatas(Registro $registro): stdClass
    {
        $criado = $registro->created_at?->toIso8601String();

        return (object) ((array) $registro->dados + ['criado_em' => $criado, 'created_at' => $criado, 'atualizado_em' => $registro->updated_at?->toIso8601String()]);
    }

    /** @param array<string, mixed> $dados */
    private function responder(array $dados): JsonResponse
    {
        return response()->json(['ok' => true] + $dados)->header('Cache-Control', 'no-store, private');
    }
}
