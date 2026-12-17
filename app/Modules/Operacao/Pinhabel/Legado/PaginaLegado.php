<?php

namespace App\Modules\Operacao\Pinhabel\Legado;

use App\Core\Modules\Entitlements;
use App\Core\Permissions\AccessResolver;
use App\Core\Tenancy\Branding;
use App\Core\Tenancy\TenantContext;
use App\Core\Users\Models\User;
use App\Modules\Operacao\Pinhabel\Legado\Acoes\Pessoas;
use App\Modules\Operacao\Pinhabel\Models\Catalogo;
use App\Modules\Operacao\Pinhabel\Models\Pessoa;
use App\Shared\Support\Color;
use Illuminate\Http\Response;
use RuntimeException;

/**
 * Serve uma página copiada da Operação da Pinhabel (ADR 0015): o HTML é o de produção, com
 * marca e cor do cliente, o contexto da pessoa logada (window.OP_CONTEXTO) e uma CSP por página.
 * Os ajustes que valem para toda página (fontes locais, sem a lista pública de pacientes, arquivos
 * na pasta própria) são feitos aqui, na hora de servir; o arquivo da página fica igual ao de produção.
 */
final readonly class PaginaLegado
{
    private const PASTA = __DIR__.'/Paginas';

    /** Imagens do Guia (PB10): fora de public/, servidas pela rota img-guia com login. */
    public const PASTA_GUIA = __DIR__.'/Guia';

    /** JS, CSS, fontes, ícones e imagens da cópia (fora de /operacao/pinhabel, que é a rota). */
    public const ARQUIVOS = '/legado-pinhabel/';

    /** Domínio de produção que aparece em links absolutos das páginas; vira link relativo. */
    private const DOMINIO_LEGADO = 'https://operacaopinhabel.medsalesbr.com/';

    /** Site antigo dos POPs, citado no Guia. */
    private const POPS_LEGADO = 'https://poperotinas.clinicapinhabel.com.br/';

    /** Endereços antigos do card Gestão que já são módulo daqui (GE3) => [permissão, rota]. */
    private const GESTAO_LEGADO = [
        'painelcomercial.clinicapinhabel.com.br' => ['painelcomercial.painel.manage', 'painelcomercial.pagina'],
        'gestao.clinicapinhabel.com.br' => ['painelcomercial.painel.manage', 'painelcomercial.pagina'],
        'painelcentral.clinicapinhabel.com.br' => ['painelcontrole.painel.view', 'painelcontrole.pagina'],
        'gestaopinhabel.medsalesbr.com' => ['painelcontrole.painel.view', 'painelcontrole.pagina'],
    ];

    public function __construct(
        private AccessResolver $access,
        private Entitlements $entitlements,
        private TenantContext $context,
    ) {}

    /** @return list<string> ids das telas que a pessoa pode abrir */
    public function telas(User $user): array
    {
        return array_values(array_filter(array_keys(Telas::TELAS), fn (string $tela): bool => $this->access->allows($user, Telas::permissao($tela))));
    }

    /** Entra no hub quem tem alguma tela ou pode mexer nas Configurações. */
    public function temAcesso(User $user): bool
    {
        return $this->entitlements->feature('operacao.pinhabel_painel')
            && ($this->telas($user) !== [] || $this->access->allows($user, 'operacao.pinhabel_configuracoes.manage'));
    }

    /** Só tem telas de consulta (o médico com a Agenda dos médicos): não usa as ações abertas a todo o painel. */
    public function soConsulta(User $user): bool
    {
        return array_diff($this->telas($user), Telas::SO_CONSULTA) === []
            && ! $this->access->allows($user, 'operacao.pinhabel_configuracoes.manage');
    }

    public function hub(User $user): Response
    {
        return $this->responder($user, $this->ler('index.html'), []);
    }

    /** A página já foi copiada da produção? (Atalhos do Início só levam às que já existem.) */
    public function copiada(string $pagina): bool
    {
        return preg_match('/^[a-z][a-z-]+$/', $pagina) === 1 && is_file(self::PASTA."/{$pagina}.html");
    }

    /** Página copiada, se já existe; senão o aviso do card em que ela entra. */
    public function pagina(User $user, string $pagina, string $titulo, string $card): Response
    {
        if (preg_match('/^[a-z][a-z-]+$/', $pagina) === 1 && is_file(self::PASTA."/{$pagina}.html")) {
            $html = $this->ler("{$pagina}.html");
            // Quem abre a Solicitação Cirúrgica pelo hub, sem o Painel cirúrgico, volta para o hub (PB15).
            if ($pagina === 'solicitar-cirurgia' && ! $this->access->allows($user, Telas::permissao('painel_cirurgico'))) {
                $html = str_replace('<a href="painel-consultora.html" class="topbar-back">', '<a href="index.html" class="topbar-back">', $html);
            }

            // Quem tem Processos e Rotinas no sistema (ADR 0021) não sai mais para o site antigo dos POPs.
            if ($pagina === 'form-guia' && $this->access->allows($user, 'processos.painel.view')) {
                $html = str_replace(['"'.self::POPS_LEGADO.'"', '>poperotinas.clinicapinhabel.com.br<'], ['"'.e(route('processos.pagina', absolute: false)).'"', '>Processos e Rotinas<'], $html);
            }

            return $this->responder($user, $html, []);
        }

        return $this->responder($user, $this->ler('aguardando.html'), [
            '%%TITULO%%' => e($titulo),
            '%%CARD%%' => e($card),
        ]);
    }

    /**
     * Chaves do legado (data-permissao / Op.temPermissao) liberadas para a pessoa;
     * "configuracoes" (a engrenagem) vem da permissão de Configurações.
     *
     * @return list<string>
     */
    public function chaves(User $user): array
    {
        $chaves = array_map(fn (string $tela): string => Telas::TELAS[$tela]['chave'], $this->telas($user));
        if ($this->access->allows($user, 'operacao.pinhabel_configuracoes.manage')) {
            $chaves[] = Telas::CHAVE_CONFIG;
        }

        return $chaves;
    }

    /**
     * Admin no legado = todos os cards marcados (os sub-acessos não contam).
     *
     * @param  list<string>  $chaves
     */
    public function ehAdmin(array $chaves): bool
    {
        return array_diff(Telas::chavesPrincipais(), $chaves) === [];
    }

    /** @param array<string, string> $extras */
    private function responder(User $user, string $html, array $extras): Response
    {
        $tenant = $this->context->current() ?? throw new RuntimeException('Página do cliente sem cliente no contexto.');
        $marca = Branding::of($tenant);
        $cor = $marca->primary();
        $escura = Color::mix($cor, '#000000', 0.45);
        $nonce = base64_encode(random_bytes(18));
        [$r, $g, $b] = Color::rgb($cor);

        $pessoa = Pessoa::query()->where('user_id', $user->id)->first();

        $contexto = [
            'nome' => $user->name,
            'permissoes' => $this->chaves($user),
            // Consultora: o legado guarda o próprio nome dela; vazio = não é.
            'consultora' => $pessoa?->consultora === true ? $user->name : '',
            'urlGestao' => $this->gestao($user, $pessoa?->url_gestao),
            // Tela Operadoras: o login e os acessos ficam na Equipe e nos Perfis.
            'equipeUrl' => $this->access->allows($user, 'core.usuario.view') ? route('employees.index', absolute: false) : null,
            'apiUrl' => route('operacao_pinhabel.legado.api', absolute: false),
            'sairUrl' => route('logout', absolute: false),
            'inicioUrl' => route('dashboard', absolute: false),
            'csrf' => csrf_token(),
        ];

        // No legado, data/catalogo.js trazia a lista de pacientes (pública) e os protocolos da Venda de
        // Protocolo. A cópia não traz pacientes; os protocolos vêm do catálogo "Serviços" da engrenagem (PB05).
        $catalogo = [
            'pacientes' => [],
            'servicos' => Catalogo::query()->where('tipo', 'servicos')->orderBy('nome')->pluck('nome')->all(),
        ];

        $cabecalho = implode("\n", [
            '<base href="'.e(rtrim(route('operacao_pinhabel.home', absolute: false), '/').'/').'">',
            '<meta name="csrf-token" content="'.e(csrf_token()).'">',
            '<script nonce="'.$nonce.'">window.OP_CONTEXTO = '.json_encode($contexto, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR).';</script>',
            '<script nonce="'.$nonce.'">window.__CATALOGO__ = '.json_encode($catalogo, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR).';</script>',
            // Com o <base>, um link "#secao" iria para o hub: aqui ele rola na própria página, como no legado.
            '<script nonce="'.$nonce.'">document.addEventListener("click",function(e){var a=e.target.closest&&e.target.closest(\'a[href^="#"]\');if(!a||e.defaultPrevented)return;e.preventDefault();var id=a.getAttribute("href").slice(1),el=id&&document.getElementById(id);if(el){el.scrollIntoView({behavior:"smooth"});history.replaceState(null,"",location.pathname+location.search+"#"+id);}});</script>',
            '<link rel="stylesheet" href="shared/fonts.css">',
            // Cor do cliente no lugar do azul fixo do legado; html:root vence o :root da página.
            "<style>html:root{--gold:{$cor};--gold-light:".Color::mix($cor, '#ffffff', 0.35).";--gold-dark:{$escura};--white:{$escura};--card-bg:rgba({$r},{$g},{$b},.05);--card-border:rgba({$r},{$g},{$b},.18)}</style>",
        ]);

        $html = $this->ajustesDaCopia($html);

        // O cabeçalho do SaaS entra logo depois do <meta charset>, antes de qualquer script da página.
        $html = (string) preg_replace('/(<meta charset="UTF-8">)/i', '$1'."\n".$cabecalho, $html, 1);

        // Todo <script> inline da página recebe o nonce; handlers inline (onclick="") entram por hash.
        $html = str_replace('<script>', '<script nonce="'.$nonce.'">', $html);
        $hashes = $this->hashesDosHandlers($html);

        // Arquivos da cópia na pasta própria; "?v=" do legado ganha a data do arquivo (sem cópia velha no navegador).
        // img-guia/ fica relativo à página: abre pela rota do módulo, com login.
        $html = (string) preg_replace_callback('#\b(href|src)="/?((?:shared|icons)/[A-Za-z0-9._/-]+)(\?[^"]*)?"#', function (array $m): string {
            $arquivo = public_path(ltrim(self::ARQUIVOS, '/').$m[2]);
            $versao = is_file($arquivo) ? (string) filemtime($arquivo) : '0';
            $consulta = ($m[3] ?? '') === '' ? '?' : $m[3].'&';

            return $m[1].'="'.self::ARQUIVOS.$m[2].$consulta.'m='.$versao.'"';
        }, $html);

        $html = strtr($html, $extras + [
            '%%INICIO_URL%%' => e(route('dashboard', absolute: false)),
            '%%MARCA%%' => e($tenant->name),
            '%%MARCA_CURTA%%' => e($marca->shortName),
            '%%COR%%' => $cor,
        ]);

        return response($html)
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
                "frame-ancestors 'none'",
            ]));
    }

    /**
     * Ajustes que valem para toda página copiada, sem mexer no arquivo de produção:
     * sem a lista pública de pacientes (data/catalogo.js), sem fontes do Google e sem o manifesto do app
     * (as fontes vêm do sistema), e links absolutos do domínio antigo viram relativos.
     */
    private function ajustesDaCopia(string $html): string
    {
        $html = (string) preg_replace([
            '#\s*<script src="data/catalogo\.js[^"]*"></script>#',
            '#\s*<link rel="preconnect" href="https://fonts\.(googleapis|gstatic)\.com"[^>]*>#',
            '#\s*<link href="https://fonts\.googleapis\.com/[^"]*" rel="stylesheet">#',
            '#\s*<link rel="manifest" href="/manifest\.webmanifest">#',
        ], '', $html);

        return str_replace('href="'.self::DOMINIO_LEGADO, 'href="', $html);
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
     * Para onde vai o card Gestão: o módulo daqui no lugar do site antigo que a pessoa usava. Sem endereço no cadastro,
     * o Painel Comercial. O link individual antigo da vendedora (/v/…) abre o painel dela, pelo login.
     */
    private function gestao(User $user, ?string $url): ?string
    {
        $url = $url !== null && Pessoas::urlGestaoValida($url) ? $url : null;
        $partes = parse_url($url ?? 'https://painelcomercial.clinicapinhabel.com.br/');
        $modulo = is_array($partes) ? (self::GESTAO_LEGADO[mb_strtolower($partes['host'] ?? '')] ?? null) : null;
        if ($modulo !== null && $modulo[1] === 'painelcomercial.pagina' && str_starts_with($partes['path'] ?? '/', '/v/')) {
            $modulo = ['painelcomercial.individual.view', 'painelcomercial.meu'];
        }

        return $modulo !== null && $this->access->allows($user, $modulo[0]) ? route($modulo[1], absolute: false) : $url;
    }

    private function ler(string $arquivo): string
    {
        $conteudo = file_get_contents(self::PASTA.'/'.$arquivo);

        return $conteudo === false ? throw new RuntimeException("Página copiada não encontrada: {$arquivo}") : $conteudo;
    }
}
