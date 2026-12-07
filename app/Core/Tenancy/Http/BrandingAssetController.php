<?php

namespace App\Core\Tenancy\Http;

use App\Core\Tenancy\Branding;
use App\Core\Tenancy\Models\Tenant;
use App\Core\Tenancy\TenantContext;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Logo e tema do cliente do host. Públicos de propósito: aparecem na tela de login. */
final readonly class BrandingAssetController
{
    public function __construct(private TenantContext $context) {}

    public function logo(?Tenant $tenant = null): StreamedResponse
    {
        $tenant ??= $this->context->current() ?? abort(404);
        $path = Branding::of($tenant)->logoPath ?? abort(404);
        abort_unless(Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, 'logo.png', [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function theme(?Tenant $tenant = null): Response
    {
        $tenant ??= $this->context->current() ?? abort(404);
        $css = ':root{'.implode('', array_map(
            fn (string $name, string $value): string => "{$name}:{$value};",
            array_keys($palette = Branding::of($tenant)->palette()),
            $palette,
        )).'}';

        return response($css, 200, ['Content-Type' => 'text/css; charset=utf-8', 'Cache-Control' => 'public, max-age=86400']);
    }
}
