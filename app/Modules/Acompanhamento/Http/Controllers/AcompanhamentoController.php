<?php

namespace App\Modules\Acompanhamento\Http\Controllers;

use App\Core\Modules\Entitlements;
use App\Core\Tenancy\Branding;
use App\Core\Tenancy\TenantContext;
use App\Modules\Acompanhamento\Despachante;
use App\Modules\Acompanhamento\Telas;
use App\Modules\Operacao\Http\Controllers\Concerns;
use App\Modules\Operacao\Legado\AcaoRecusada;
use Illuminate\Foundation\Vite;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Acompanhamento copiado da produção (ADR 0013): cada caminho do painel abre a mesma página,
 * que monta a tela React pelo endereço (como o Next fazia), e a porta do sb.chamar.
 */
final class AcompanhamentoController
{
    use Concerns;

    public function pagina(Request $request, TenantContext $context, Vite $vite, Entitlements $entitlements, string $resto = ''): Response
    {
        $user = $this->actor($request);
        // ADR 0019: cada tela é um submódulo; desligado, a tela não existe para o cliente.
        abort_unless($entitlements->feature('acompanhamento.'.Telas::funcionalidadeDoCaminho($resto)), 404);
        $tenant = $context->current() ?? throw new RuntimeException('Página do cliente sem cliente no contexto.');
        $marca = Branding::of($tenant);
        $nonce = base64_encode(random_bytes(18));
        $vite->useCspNonce($nonce);

        $contexto = [
            'base' => rtrim(route('acompanhamento.home', absolute: false), '/'),
            'apiUrl' => route('acompanhamento.api', absolute: false),
            // AC03c: papel timbrado da receita (POST envia; GET e DELETE em /{arquivo}).
            'receituarioModeloUrl' => route('acompanhamento.receituario.modelo.enviar', absolute: false),
            'csrf' => csrf_token(),
            // AC03c: Configurações > Gerais > Usuários abre a Equipe do SaaS (usuários e perfis são do core).
            'equipeUrl' => route('employees.index', absolute: false),
            'nome' => $user->name,
            'marca' => $tenant->name,
            'marcaCurta' => $marca->shortName,
            'logoUrl' => $marca->logoPath === null ? null : route('branding.logo', ['v' => $marca->version], absolute: false),
            'sairUrl' => route('logout', absolute: false),
            'entrarUrl' => route('login', absolute: false),
            'operacaoUrl' => rtrim(route('operacao.home', absolute: false), '/'),
            'inicioUrl' => route('dashboard', absolute: false),
            // Submódulos liberados (ADR 0019): a barra esconde o que o cliente não tem.
            'telas' => array_values(array_filter(array_keys(Telas::TELAS), fn (string $tela): bool => $entitlements->feature('acompanhamento.'.$tela))),
        ];

        $resposta = response()->view('acompanhamento::pagina', [
            'nonce' => $nonce,
            'titulo' => $tenant->name,
            'contexto' => $contexto,
        ])->header('Cache-Control', 'no-store, private');

        // Com o servidor do Vite (dev), a página fica sem CSP própria, como as outras do SaaS.
        if (! $vite->isRunningHot()) {
            $resposta->header('Content-Security-Policy', implode('; ', [
                "default-src 'self'",
                "script-src 'self' 'nonce-{$nonce}'",
                // As telas copiadas usam style={{...}} do React em vários lugares.
                "style-src 'self' 'unsafe-inline'",
                "img-src 'self' data: blob:",
                "font-src 'self'",
                "connect-src 'self'",
                // O agendar da Operação abre embutido, na mesma origem.
                "frame-src 'self'",
                "object-src 'none'",
                "base-uri 'self'",
                "form-action 'self'",
                "frame-ancestors 'none'",
            ]));
        }

        return $resposta;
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
            $resultado = $despachante->executar($this->actor($request), $acao, $dados);

            // "Nada encontrado" é null, como o maybeSingle() do legado (o json() viraria {}).
            return $resultado === null ? new JsonResponse('null', json: true) : response()->json($resultado);
        } catch (AcaoRecusada $e) {
            return response()->json(['erro' => $e->getMessage()], $e->status);
        }
    }
}
