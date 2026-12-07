<?php

namespace App\Modules\Operacao\Http\Controllers;

use App\Core\Modules\Entitlements;
use App\Core\Permissions\AccessResolver;
use App\Modules\Operacao\Legado\AcaoRecusada;
use App\Modules\Operacao\Legado\Despachante;
use App\Modules\Operacao\Legado\PaginaLegado;
use App\Modules\Operacao\Legado\Telas;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Operação copiada do legado (ADR 0012): hub, páginas e a porta do Op.callApi.
 * A permissão depende da tela ou da ação; é checada aqui, como no índice do módulo.
 */
final class LegadoController
{
    use Concerns;

    public function __construct(private readonly PaginaLegado $pagina) {}

    public function home(Request $request): Response
    {
        $user = $this->actor($request);
        // Sem nenhuma tela do painel nem as Configurações, a pessoa não tem o que ver aqui.
        abort_unless($this->pagina->temAcesso($user), 403);

        return $this->pagina->hub($user);
    }

    public function pagina(Request $request, string $pagina): Response|RedirectResponse
    {
        $user = $this->actor($request);
        $pagina = preg_replace('/\.html$/', '', $pagina) ?? $pagina;

        if ($pagina === 'index') {
            return redirect()->route('operacao.home');
        }

        $tela = Telas::pagina($pagina);
        abort_if($tela === null || ! $this->pagina->temAcesso($user), 404);
        // Card não liberado ao cliente (submódulo, ADR 0018): não existe para ele.
        abort_unless(app(Entitlements::class)->feature('operacao.'.Telas::funcionalidade($tela['tela'])), 404);
        abort_unless(app(AccessResolver::class)->allows($user, Telas::permissao($tela['tela'])), 403);

        return $this->pagina->pagina($user, $pagina, $tela['label'], $tela['card'], $request->query('embed') === '1');
    }

    public function api(Request $request, Despachante $despachante): JsonResponse
    {
        $acao = $request->input('acao');
        $dados = $request->input('dados', []);

        if (! is_string($acao) || ! is_array($dados)) {
            return response()->json(['erro' => 'Pedido inválido'], 422);
        }

        try {
            /** @var array<string, mixed> $dados */
            return response()->json($despachante->executar($this->actor($request), $acao, $dados));
        } catch (AcaoRecusada $e) {
            return response()->json(['erro' => $e->getMessage()], $e->status);
        }
    }
}
