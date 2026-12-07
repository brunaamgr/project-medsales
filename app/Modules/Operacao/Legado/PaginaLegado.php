<?php

namespace App\Modules\Operacao\Legado;

use App\Core\Modules\Entitlements;
use App\Core\Permissions\AccessResolver;
use App\Core\Tenancy\Branding;
use App\Core\Tenancy\TenantContext;
use App\Core\Users\Models\Membership;
use App\Core\Users\Models\User;
use App\Modules\Operacao\Legado\Acoes\Saidas;
use App\Modules\Operacao\Models\Legado\Configuracao;
use App\Shared\Support\Color;
use Illuminate\Http\Response;
use RuntimeException;

/**
 * Serve uma página copiada da Operação do legado (ADR 0012): o HTML é o de produção, com
 * marca e cor do cliente, o contexto da pessoa logada (window.OP_CONTEXTO) e uma CSP por página
 * (nonce no script da página; estilos inline do legado liberados).
 */
final readonly class PaginaLegado
{
    private const PASTA = __DIR__.'/Paginas';

    /** JS, CSS e fontes do legado (fora de /operacao, que é a rota). */
    public const ARQUIVOS = '/legado-operacao/shared/';

    public function __construct(
        private AccessResolver $access,
        private Entitlements $entitlements,
        private TenantContext $context,
    ) {}

    /** @return list<string> ids das telas que a pessoa pode abrir (Op.TELAS) */
    public function telas(User $user): array
    {
        return array_values(array_filter(array_keys(Telas::TELAS), fn (string $tela): bool => $this->access->allows($user, Telas::permissao($tela))));
    }

    /** Entra no hub quem tem alguma tela ou pode mexer nas Configurações. */
    public function temAcesso(User $user): bool
    {
        return $this->entitlements->feature('operacao.painel')
            && ($this->telas($user) !== [] || $this->access->allows($user, 'operacao.configuracoes.manage'));
    }

    public function hub(User $user): Response
    {
        $pode = $this->access->allows($user, 'operacao.configuracoes.manage');

        return $this->responder($user, $this->ler('index.html'), [
            '%%ENGRENAGEM%%' => $pode ? '' : ' style="display:none"',
            '%%EQUIPE_URL%%' => e(route('employees.index', absolute: false)),
            '%%INICIO_URL%%' => e(route('dashboard', absolute: false)),
        ]);
    }

    /** Páginas que o Acompanhamento copiado abre embutidas (?embed=1), só na mesma origem (ADR 0013). */
    public const EMBUTIVEIS = ['form-nova-consulta'];

    /** Página copiada, se já existe; senão o aviso do card em que ela entra. */
    public function pagina(User $user, string $pagina, string $titulo, string $card, bool $embed = false): Response
    {
        if (preg_match('/^form-[a-z-]+$/', $pagina) === 1 && is_file(self::PASTA."/{$pagina}.html")) {
            return $this->responder($user, $this->ler("{$pagina}.html"), [], $embed && in_array($pagina, self::EMBUTIVEIS, true));
        }

        return $this->aguardando($user, $titulo, $card);
    }

    /** Página que ainda não foi copiada: avisa em qual card ela entra, no visual do legado. */
    public function aguardando(User $user, string $titulo, string $card): Response
    {
        return $this->responder($user, $this->ler('aguardando.html'), [
            '%%TITULO%%' => e($titulo),
            '%%CARD%%' => e($card),
        ]);
    }

    /** @param array<string, string> $extras */
    private function responder(User $user, string $html, array $extras, bool $embutivel = false): Response
    {
        $tenant = $this->context->current() ?? throw new RuntimeException('Página do cliente sem cliente no contexto.');
        $marca = Branding::of($tenant);
        $cor = $marca->primary();
        $nonce = base64_encode(random_bytes(18));
        [$r, $g, $b] = Color::rgb($cor);

        $contexto = [
            'nome' => $user->name,
            'telas' => $this->telas($user),
            'admin' => $this->access->allows($user, 'core.usuario.view'),
            'categoriasOcultas' => $this->access->allows($user, 'operacao.saidas_socios.view') ? [] : Saidas::CATEGORIAS_SOCIOS,
            'equipe' => $this->equipe(),
            'equipeUrl' => $this->access->allows($user, 'core.usuario.view') ? route('employees.index', absolute: false) : null,
            'apiUrl' => route('operacao.legado.api', absolute: false),
            'sairUrl' => route('logout', absolute: false),
            'csrf' => csrf_token(),
            'agenda' => $this->regrasDaAgenda(),
        ];

        $cabecalho = implode("\n", [
            '<base href="'.e(rtrim(route('operacao.home', absolute: false), '/').'/').'">',
            '<meta name="csrf-token" content="'.e(csrf_token()).'">',
            '<script nonce="'.$nonce.'">window.OP_CONTEXTO = '.json_encode($contexto, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR).';</script>',
            // Com o <base>, um link "#secao" iria para o hub: aqui ele rola na própria página, como no legado.
            '<script nonce="'.$nonce.'">document.addEventListener("click",function(e){var a=e.target.closest&&e.target.closest(\'a[href^="#"]\');if(!a||e.defaultPrevented)return;e.preventDefault();var id=a.getAttribute("href").slice(1),el=id&&document.getElementById(id);if(el){el.scrollIntoView({behavior:"smooth"});history.replaceState(null,"",location.pathname+location.search+"#"+id);}});</script>',
            // html:root vence o :root do form-style.css, que vem depois.
            "<style>html:root{--gold:{$cor};--gold-light:".Color::mix($cor, '#ffffff', 0.3).';--gold-dark:'.Color::mix($cor, '#000000', 0.21).";--card-bg:rgba({$r},{$g},{$b},.04)}</style>",
        ]);

        $html = $this->linksDaClinica($html, $user);

        // Todo <script> inline da página recebe o nonce; handlers inline (onclick="") entram por hash.
        $html = str_replace('<script>', '<script nonce="'.$nonce.'">', $html);
        $hashes = $this->hashesDosHandlers($html);

        // Os arquivos compartilhados ficam em pasta própria; a página continua igual à de produção.
        // O "?v=" do legado é fixo: soma a data do arquivo para o navegador não usar uma cópia antiga.
        $html = (string) preg_replace_callback('/\b(href|src)="shared\/([A-Za-z0-9._\/-]+)(\?[^"]*)?"/', function (array $m): string {
            $arquivo = public_path(ltrim(self::ARQUIVOS, '/').$m[2]);
            $versao = is_file($arquivo) ? (string) filemtime($arquivo) : '0';
            $consulta = ($m[3] ?? '') === '' ? '?' : $m[3].'&';

            return $m[1].'="'.self::ARQUIVOS.$m[2].$consulta.'m='.$versao.'"';
        }, $html);

        $html = strtr($html, $extras + [
            '%%CABECALHO%%' => $cabecalho,
            '%%NONCE%%' => $nonce,
            '%%MARCA%%' => e($tenant->name),
            '%%MARCA_CURTA%%' => e($marca->shortName),
            '%%COR%%' => $cor,
            '%%COR_ESCURA%%' => Color::mix($cor, '#000000', 0.21),
        ]);

        $resposta = response($html)
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('Cache-Control', 'no-store, private')
            ->header('Content-Security-Policy', implode('; ', [
                "default-src 'self'",
                "script-src 'self' 'nonce-{$nonce}'".($hashes === [] ? '' : " 'unsafe-hashes' ".implode(' ', $hashes)),
                "style-src 'self' 'unsafe-inline'",
                "img-src 'self' data:",
                "font-src 'self'",
                "connect-src 'self'",
                "object-src 'none'",
                "base-uri 'self'",
                "form-action 'self'",
                // Embutida no Acompanhamento: só a mesma origem pode abrir dentro de um iframe.
                $embutivel ? "frame-ancestors 'self'" : "frame-ancestors 'none'",
            ]));

        return $embutivel ? $resposta->header('X-Frame-Options', 'SAMEORIGIN') : $resposta;
    }

    /** Token do HTML => chave de configuração com o link da clínica (o que era fixo no legado). */
    private const LINKS = ['%%LINK_PREANAMNESE%%' => 'link_preanamnese', '%%LINK_TERMOS%%' => 'link_termos'];

    /**
     * Preenche os links da clínica; sem link configurado (https), o elemento <a> some da página.
     * Com as Respostas da Pré-anamnese liberadas (ADR 0014 e 0020), o card abre as Respostas no próprio sistema, para quem pode ver.
     */
    private function linksDaClinica(string $html, User $user): string
    {
        if (str_contains($html, '%%LINK_PREANAMNESE%%') && $this->entitlements->feature('preanamnese.respostas')) {
            $html = $this->access->allows($user, 'preanamnese.respostas.view')
                ? (string) preg_replace('#href="%%LINK_PREANAMNESE%%" target="_blank" rel="noopener"#', 'href="'.e(route('preanamnese.pagina', absolute: false)).'"', $html)
                : (string) preg_replace('#\s*<a[^>]*href="%%LINK_PREANAMNESE%%".*?</a>#s', '', $html);
        }

        foreach (self::LINKS as $token => $chave) {
            if (! str_contains($html, $token)) {
                continue;
            }
            $link = Configuracao::query()->where('chave', $chave)->value('valor');
            if (is_string($link) && preg_match('#^https://[^\s"<>]+$#', $link) === 1) {
                $html = str_replace($token, e($link), $html);
            } else {
                $html = (string) preg_replace('#\s*<a\b[^>]*href="'.preg_quote($token, '#').'".*?</a>#s', '', $html);
            }
        }

        return $html;
    }

    /**
     * Hash CSP de cada handler inline (onclick="..." etc.), como o navegador calcula: sobre o valor do atributo.
     *
     * @return list<string>
     */
    private function hashesDosHandlers(string $html): array
    {
        preg_match_all('/\son[a-z]+="([^"]*)"/', $html, $m);

        return array_values(array_unique(array_map(
            fn (string $codigo): string => "'sha256-".base64_encode(hash('sha256', html_entity_decode($codigo, ENT_QUOTES | ENT_HTML5), true))."'",
            $m[1],
        )));
    }

    /**
     * Regras da agenda que no legado eram fixas no código da clínica: profissionais do
     * Acompanhamento e os tipos de cada um, profissional padrão e valores sugeridos.
     *
     * @return array<string, mixed>
     */
    private function regrasDaAgenda(): array
    {
        $valor = Configuracao::query()->where('chave', 'agenda_regras')->value('valor');
        $regras = is_string($valor) ? json_decode($valor, true) : null;

        return is_array($regras) ? Configuracao::regrasDaAgenda($regras) : [];
    }

    /** @return list<array{nome: string}> pessoas ativas do cliente (as "operadoras" do legado) */
    private function equipe(): array
    {
        return Membership::query()->where('status', 'active')->with('user:id,name')->get()
            ->map(fn (Membership $m): ?string => $m->user?->name)->filter()->sort()->values()
            ->map(fn (string $nome): array => ['nome' => $nome])->all();
    }

    private function ler(string $arquivo): string
    {
        $conteudo = file_get_contents(self::PASTA.'/'.$arquivo);

        return $conteudo === false ? throw new RuntimeException("Página copiada não encontrada: {$arquivo}") : $conteudo;
    }
}
