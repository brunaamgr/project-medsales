<?php

namespace App\Shared\Legado;

use App\Core\Tenancy\Branding;
use App\Core\Tenancy\TenantContext;
use App\Shared\Support\Color;
use Illuminate\Http\Response;
use RuntimeException;

/**
 * Serve uma página copiada de um sistema externo do cliente (ADR 0021). O HTML é o de produção; aqui entram
 * a marca e a cor do cliente, o contexto da tela (window.MS_CONTEXTO), as fontes locais e uma CSP por nonce.
 * As permissões continuam sendo conferidas na rota e na API: o contexto só decide o que a tela mostra.
 */
final readonly class PaginaCopiada
{
    /** Fontes das páginas copiadas (Poppins, Inter), servidas do próprio domínio. */
    private const FONTES = '/legado-pinhabel/shared/fonts.css';

    public function __construct(private TenantContext $context) {}

    /**
     * @param  string  $arquivo  caminho do HTML, fixo no código do módulo
     * @param  array<string, mixed>  $contexto  vira window.MS_CONTEXTO
     * @param  array<string, string>  $cores  variável CSS da página => papel: cor, clara, escura, suave ou borda
     * @param  bool  $embutir  a página pode abrir em iframe do próprio sistema
     */
    public function servir(string $arquivo, array $contexto, array $cores = [], bool $embutir = false): Response
    {
        $html = is_file($arquivo) ? file_get_contents($arquivo) : false;
        if ($html === false) {
            throw new RuntimeException('Página copiada não encontrada: '.basename($arquivo));
        }
        $tenant = $this->context->current() ?? throw new RuntimeException('Página do cliente sem cliente no contexto.');
        $marca = Branding::of($tenant);
        $nonce = base64_encode(random_bytes(18));

        $contexto += ['csrf' => csrf_token(), 'inicioUrl' => route('dashboard', absolute: false), 'marca' => $tenant->name];
        $cabecalho = implode("\n", [
            '<meta name="robots" content="noindex, nofollow">',
            '<link rel="icon" href="'.e(route('branding.logo', absolute: false)).'">',
            '<link rel="stylesheet" href="'.self::publico(self::FONTES).'">',
            '<script nonce="'.$nonce.'">window.MS_CONTEXTO = '.json_encode($contexto, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR).';</script>',
            self::estilo($marca->primary(), $cores),
        ]);

        $html = str_replace('<script>', '<script nonce="'.$nonce.'">', $html);
        $html = (string) preg_replace_callback('/%%PUBLICO:([a-z0-9\/._-]+)%%/i', fn (array $m): string => self::publico('/'.$m[1]), $html);
        $html = strtr($html, [
            '%%CABECALHO%%' => $cabecalho,
            '%%MARCA%%' => e($tenant->name),
            '%%LOGO_URL%%' => e(route('branding.logo', absolute: false)),
            '%%INICIO_URL%%' => e(route('dashboard', absolute: false)),
        ]);

        return response($html)
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('Cache-Control', 'no-store, private')
            ->header('X-Frame-Options', $embutir ? 'SAMEORIGIN' : 'DENY')
            ->header('Content-Security-Policy', implode('; ', [
                "default-src 'self'",
                "script-src 'self' 'nonce-{$nonce}'",
                "style-src 'self' 'unsafe-inline'",
                "img-src 'self' data:",
                "font-src 'self'",
                "connect-src 'self'",
                "frame-src 'self'",
                "object-src 'none'",
                "base-uri 'self'",
                "form-action 'self'",
                'frame-ancestors '.($embutir ? "'self'" : "'none'"),
            ]));
    }

    /** Caminho público com a data do arquivo, para o navegador não usar cópia antiga. */
    private static function publico(string $caminho): string
    {
        $arquivo = public_path(ltrim($caminho, '/'));

        return $caminho.'?m='.(is_file($arquivo) ? filemtime($arquivo) : 0);
    }

    /** @param array<string, string> $cores */
    private static function estilo(string $cor, array $cores): string
    {
        if ($cores === []) {
            return '';
        }
        [$r, $g, $b] = Color::rgb($cor);
        $papeis = [
            'cor' => $cor,
            'clara' => Color::mix($cor, '#ffffff', 0.35),
            'escura' => Color::mix($cor, '#000000', 0.45),
            'suave' => "rgba({$r},{$g},{$b},.08)",
            'borda' => "rgba({$r},{$g},{$b},.22)",
        ];
        $css = '';
        foreach ($cores as $variavel => $papel) {
            $css .= "{$variavel}:{$papeis[$papel]};";
        }

        // html:root vence o :root da página.
        return "<style>html:root{{$css}}</style>";
    }
}
