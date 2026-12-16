<?php

namespace App\Modules\Operacao\Pinhabel\Http\Controllers;

use App\Core\Modules\Entitlements;
use App\Core\Permissions\AccessResolver;
use App\Core\Users\Models\User;
use App\Modules\Operacao\Pinhabel\Legado\AcaoRecusada;
use App\Modules\Operacao\Pinhabel\Legado\Despachante;
use App\Modules\Operacao\Pinhabel\Legado\PaginaLegado;
use App\Modules\Operacao\Pinhabel\Legado\Telas;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Operação copiada da Pinhabel (ADR 0015): hub, páginas e a porta do Op.callApi.
 * A permissão depende da tela ou da ação; é checada aqui.
 */
final class LegadoController
{
    public function __construct(private readonly PaginaLegado $pagina) {}

    public function home(Request $request): Response
    {
        $user = $this->actor($request);
        abort_unless($this->pagina->temAcesso($user), 403);

        // Quem só tem a Agenda dos médicos não tem card no hub: vai direto para ela (PB16).
        if ($this->pagina->soConsulta($user)) {
            return redirect()->route('operacao_pinhabel.legado.pagina', ['pagina' => 'agenda-medicos']);
        }

        return $this->pagina->hub($user);
    }

    public function pagina(Request $request, string $pagina): Response|RedirectResponse
    {
        $user = $this->actor($request);
        $pagina = preg_replace('/\.html$/', '', $pagina) ?? $pagina;

        if ($pagina === 'index') {
            return redirect()->route('operacao_pinhabel.home');
        }

        $tela = Telas::pagina($pagina);
        abort_if($tela === null || ! $this->pagina->temAcesso($user), 404);

        $permissoes = ['operacao.pinhabel_configuracoes.manage'];
        if ($tela['tela'] !== null) {
            // Card não liberado ao cliente (submódulo, ADR 0018): não existe para ele.
            $liberadas = array_filter(Telas::liberadaPor($tela['tela']), fn (string $id): bool => app(Entitlements::class)->feature('operacao.'.Telas::funcionalidade($id)));
            abort_if($liberadas === [], 404);
            $permissoes = array_map(Telas::permissao(...), $liberadas);
        }
        abort_if(array_filter($permissoes, fn (string $p): bool => app(AccessResolver::class)->allows($user, $p)) === [], 403);

        return $this->pagina->pagina($user, $pagina, $tela['label'], $tela['card']);
    }

    /** Imagem do Guia da Operação (PB10): servida só para quem abre o Guia. */
    public function imagemGuia(Request $request, string $arquivo): BinaryFileResponse
    {
        $user = $this->actor($request);
        abort_unless($this->pagina->temAcesso($user) && app(AccessResolver::class)->allows($user, Telas::permissao('guia')), 403);
        $caminho = PaginaLegado::PASTA_GUIA.'/'.basename($arquivo);
        abort_unless(is_file($caminho), 404);

        return response()->file($caminho, ['Content-Type' => 'image/png', 'Cache-Control' => 'private, max-age=86400']);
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

    private function actor(Request $request): User
    {
        $user = $request->user();

        return $user instanceof User ? $user : abort(403);
    }
}
