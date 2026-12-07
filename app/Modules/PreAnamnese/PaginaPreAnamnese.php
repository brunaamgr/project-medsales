<?php

namespace App\Modules\PreAnamnese;

use App\Core\Modules\Entitlements;
use App\Core\Permissions\AccessResolver;
use App\Core\Tenancy\Branding;
use App\Core\Tenancy\Models\Tenant;
use App\Core\Tenancy\TenantContext;
use App\Core\Users\Models\User;
use App\Modules\PreAnamnese\Models\Versao;
use Illuminate\Http\Response;
use RuntimeException;

/**
 * Serve as duas páginas copiadas da pré-anamnese (ADR 0014): o formulário público da paciente e as
 * Respostas da equipe. O HTML é o de produção; muda o que era fixo da clínica (marca, intro, rodapé)
 * e a camada de dados, que vem em window.PA_CONTEXTO. CSP por nonce, como a Operação copiada.
 */
final readonly class PaginaPreAnamnese
{
    private const PASTA = __DIR__.'/Paginas';

    /** JS e fontes das páginas (fora das rotas). */
    public const ARQUIVOS = '/legado-preanamnese/';

    public function __construct(private TenantContext $context, private AccessResolver $access, private Entitlements $entitlements) {}

    public function formulario(): Response
    {
        $tenant = $this->tenant();
        $perguntas = new Perguntas(Versao::atual()->dados ?? []);
        $pagina = $perguntas->pagina();
        $marca = Branding::of($tenant);

        $rodape = e($pagina['rodape']);
        if ($pagina['site'] !== '') {
            $rotulo = (string) preg_replace('#^https://(www\.)?#', '', rtrim($pagina['site'], '/'));
            $rodape .= ($rodape === '' ? '' : ' · ').'<a href="'.e($pagina['site']).'" target="_blank" rel="noopener">'.e($rotulo).'</a>';
        }

        return $this->responder($this->ler('formulario.html'), [
            'dados' => $perguntas->etapas() === [] ? null : $perguntas->dados,
            'arquivoUrl' => route('preanamnese.publico.arquivo', absolute: false),
            'enviarUrl' => route('preanamnese.publico.enviar', absolute: false),
            'envio' => Envio::novo($tenant),
            'csrf' => csrf_token(),
        ], [
            '%%LOGO%%' => $marca->logoPath === null ? '' : '<img src="'.e(route('branding.logo', absolute: false)).'" alt="'.e($tenant->name).'">',
            '%%INTRO%%' => nl2br(e($pagina['intro']), false),
            '%%RODAPE%%' => $rodape,
        ]);
    }

    public function respostas(User $user): Response
    {
        $tenant = $this->tenant();
        $pagina = (new Perguntas(Versao::atual()->dados ?? []))->pagina();
        $assinatura = $tenant->name.($pagina['rodape'] === '' ? '' : ' · '.$pagina['rodape']);
        $pode = $this->access->allows($user, 'preanamnese.editor.manage');

        return $this->responder($this->ler('respostas.html'), [
            'apiUrl' => route('preanamnese.api', absolute: false),
            'arquivoUrl' => substr(route('preanamnese.arquivo', ['arquivo' => str_repeat('0', 26)], absolute: false), 0, -26),
            'sairUrl' => route('logout', absolute: false),
            'csrf' => csrf_token(),
            'podeEditar' => $pode,
            'assinatura' => $assinatura,
            'modelo' => Perguntas::MODELO_MINIMO,
        ], [
            '%%ENGRENAGEM%%' => $pode ? '' : ' hidden',
            // ADR 0020: o módulo não exige a Operação; sem o hub dela, volta ao Início do painel.
            '%%VOLTAR%%' => e(route($this->entitlements->feature('operacao.painel') ? 'operacao.home' : 'dashboard', absolute: false)),
            '%%FORM_URL%%' => e(route('preanamnese.publico')),
            '%%ASSINATURA%%' => e($assinatura),
        ]);
    }

    /**
     * @param  array<string, mixed>  $contexto
     * @param  array<string, string>  $extras
     */
    private function responder(string $html, array $contexto, array $extras): Response
    {
        $tenant = $this->tenant();
        $nonce = base64_encode(random_bytes(18));
        $cabecalho = implode("\n", [
            '<meta name="csrf-token" content="'.e(csrf_token()).'">',
            '<link rel="icon" href="'.e(route('branding.logo', absolute: false)).'">',
            '<link rel="stylesheet" href="'.self::asset('fonts.css').'">',
            '<script nonce="'.$nonce.'">window.PA_CONTEXTO = '.json_encode($contexto, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR).';</script>',
        ]);

        $html = str_replace('<script>', '<script nonce="'.$nonce.'">', $html);
        $html = strtr($html, $extras + [
            '%%CABECALHO%%' => $cabecalho,
            '%%NONCE%%' => $nonce,
            '%%MARCA%%' => e($tenant->name),
            '%%FORM_RENDER%%' => self::asset('form-render.js'),
        ]);

        return response($html)
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('Cache-Control', 'no-store, private')
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Content-Security-Policy', implode('; ', [
                "default-src 'self'",
                "script-src 'self' 'nonce-{$nonce}'",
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

    /** Caminho de um arquivo público com a data dele, para o navegador não usar cópia antiga. */
    private static function asset(string $arquivo): string
    {
        $caminho = public_path(ltrim(self::ARQUIVOS, '/').$arquivo);

        return self::ARQUIVOS.$arquivo.'?m='.(is_file($caminho) ? filemtime($caminho) : 0);
    }

    private function tenant(): Tenant
    {
        return $this->context->current() ?? throw new RuntimeException('Pré-anamnese sem cliente no contexto.');
    }

    private function ler(string $arquivo): string
    {
        $conteudo = file_get_contents(self::PASTA.'/'.$arquivo);

        return $conteudo === false ? throw new RuntimeException("Página copiada não encontrada: {$arquivo}") : $conteudo;
    }
}
