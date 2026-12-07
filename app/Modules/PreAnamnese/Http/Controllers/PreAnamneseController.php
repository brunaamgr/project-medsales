<?php

namespace App\Modules\PreAnamnese\Http\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Permissions\AccessResolver;
use App\Modules\Operacao\Http\Controllers\Concerns;
use App\Modules\Operacao\Legado\AcaoRecusada;
use App\Modules\PreAnamnese\Models\Arquivo;
use App\Modules\PreAnamnese\Models\Resposta;
use App\Modules\PreAnamnese\Models\Versao;
use App\Modules\PreAnamnese\PaginaPreAnamnese;
use App\Modules\PreAnamnese\Perguntas;
use App\Shared\Support\Cpf;
use App\Shared\Support\Transaction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Respostas da pré-anamnese (ADR 0014): a tela da equipe, a API dela e os anexos.
 * Legado: respostaspreanamnese, com supabase-js e senha única. Ver pede preanamnese.respostas.view (rota);
 * salvar as perguntas pede preanamnese.editor.manage, que só vale com o submódulo Editor (ADR 0020).
 */
final readonly class PreAnamneseController
{
    use Concerns;

    /** Respostas por página (o legado carregava tudo e o PostgREST cortava em 1000 sem avisar). */
    public const POR_PAGINA = 100;

    /** Chaves que a lista usa para as etiquetas (fixas no código do legado). */
    private const RESUMO = ['incomodo', 'doenca', 'area_interesse', 'tratamento_anterior', 'terapia_hormonal'];

    public function __construct(private AccessResolver $access, private AuditLogger $audit) {}

    public function pagina(Request $request, PaginaPreAnamnese $pagina): Response
    {
        return $pagina->respostas($this->actor($request));
    }

    public function api(Request $request): JsonResponse
    {
        $acao = $request->input('acao');
        $dados = $request->input('dados', []);
        if (! is_string($acao) || ! is_array($dados)) {
            return response()->json(['erro' => 'Pedido inválido'], 422);
        }

        try {
            return response()->json(match ($acao) {
                'lista' => $this->lista($dados),
                'ficha' => $this->ficha($dados),
                'config' => ['dados' => Versao::atual()?->dados],
                'config.salvar' => $this->salvar($request, $dados),
                default => throw new AcaoRecusada('Ação ainda não disponível no sistema: '.$acao),
            });
        } catch (AcaoRecusada $e) {
            return response()->json(['erro' => $e->getMessage()], $e->status);
        }
    }

    /** Abre ou baixa um anexo (no legado: link assinado de 1 h do Storage). Fica na auditoria. */
    public function arquivo(Request $request, string $arquivo): StreamedResponse
    {
        $a = Arquivo::query()->whereKey($arquivo)->whereNotNull('resposta_id')->first() ?? abort(404);
        abort_unless(Storage::disk('local')->exists($a->caminho), 404);
        $baixar = $request->query('baixar') === '1';
        $this->audit->record($baixar ? 'preanamnese.arquivo.baixado' : 'preanamnese.arquivo.aberto', $a, null, ['resposta' => $a->resposta_id]);

        return Storage::disk('local')->response($a->caminho, $a->nome, [
            'Content-Type' => $a->tipo,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; media-src 'self'; style-src 'unsafe-inline'; sandbox",
        ], $baixar ? 'attachment' : 'inline');
    }

    /**
     * @param  array<string, mixed>  $dados  {busca?, pagina?}
     * @return array{respostas: list<array<string, mixed>>, total: int, temMais: bool}
     */
    private function lista(array $dados): array
    {
        $busca = trim(is_string($dados['busca'] ?? null) ? $dados['busca'] : '');
        $pagina = max(1, (int) ($dados['pagina'] ?? 1));
        $query = Resposta::query();
        if ($busca !== '') {
            // Nome sem acento em qualquer parte; CPF completo pelo índice cego (o CPF fica cifrado).
            $digitos = Cpf::digits($busca);
            $query->where(function ($q) use ($busca, $digitos): void {
                $q->where('nome_busca', 'like', '%'.addcslashes(Resposta::normalizar($busca), '%_\\').'%');
                if (strlen($digitos) === 11) {
                    $q->orWhere('cpf_hash', Cpf::hash($digitos));
                }
            });
        }
        $total = (clone $query)->count();
        $linhas = $query->orderByDesc('criado_em')->orderByDesc('id')->forPage($pagina, self::POR_PAGINA)->get();

        return [
            'respostas' => $linhas->map(fn (Resposta $r): array => [
                'id' => $r->id,
                'nome' => $r->nome,
                'cpf' => $r->cpf,
                'criado_em' => $r->criado_em?->toIso8601String(),
                'respostas' => array_intersect_key($r->respostas, array_flip(self::RESUMO)),
            ])->values()->all(),
            'total' => $total,
            'temMais' => $pagina * self::POR_PAGINA < $total,
        ];
    }

    /**
     * @param  array<string, mixed>  $dados  {id}
     * @return array<string, mixed>
     */
    private function ficha(array $dados): array
    {
        $r = Resposta::query()->find(is_string($dados['id'] ?? null) ? $dados['id'] : '') ?? throw new AcaoRecusada('Resposta não encontrada.', 404);
        $this->audit->record('preanamnese.resposta.vista', $r);

        return ['id' => $r->id, 'nome' => $r->nome, 'cpf' => $r->cpf, 'criado_em' => $r->criado_em?->toIso8601String(), 'respostas' => $r->respostas, 'versao' => $r->versao];
    }

    /**
     * @param  array<string, mixed>  $dados  {dados}
     * @return array{numero: int}
     */
    private function salvar(Request $request, array $dados): array
    {
        $user = $this->actor($request);
        if (! $this->access->allows($user, 'preanamnese.editor.manage')) {
            throw new AcaoRecusada('Você não tem permissão para isso.', 403);
        }
        $perguntas = Perguntas::conferirParaSalvar($dados['dados'] ?? null);

        return Transaction::run(function () use ($perguntas, $user): array {
            $numero = (int) Versao::query()->lockForUpdate()->max('numero') + 1;
            $versao = Versao::query()->create(['numero' => $numero, 'dados' => $perguntas, 'criado_por' => $user->id]);
            $this->audit->record('preanamnese.perguntas.salvas', $versao, null, ['numero' => $numero]);

            return ['numero' => $numero];
        });
    }
}
