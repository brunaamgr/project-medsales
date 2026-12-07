<?php

namespace App\Core\Tenancy\Http;

use App\Core\Tenancy\Branding;
use App\Core\Tenancy\BrandingService;
use App\Core\Tenancy\Models\Tenant;
use App\Core\Tenancy\TenantContext;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** A mesma tela serve o Super Adm do cliente e o painel da plataforma. */
final readonly class BrandingController
{
    public function __construct(private TenantContext $context, private BrandingService $branding) {}

    public function edit(?Tenant $tenant = null): View
    {
        $tenant ??= $this->context->current() ?? abort(404);

        return view('branding.edit', [
            'tenant' => $tenant,
            'branding' => Branding::of($tenant),
            'platform' => $this->context->isPlatform(),
        ]);
    }

    public function update(Request $request, ?Tenant $tenant = null): RedirectResponse
    {
        $tenant ??= $this->context->current() ?? abort(404);
        $data = $request->validate([
            'color' => ['required', 'string', 'regex:/^#?([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/'],
            'short_name' => ['nullable', 'string', 'max:40'],
            'logo' => ['nullable', 'file', 'max:1024'],
            'remove_logo' => ['nullable', 'boolean'],
        ], ['color.regex' => 'Informe uma cor no formato #RRGGBB.', 'logo.max' => 'Envie uma imagem de até 1 MB.'], ['short_name' => 'nome curto', 'color' => 'cor']);

        $this->branding->update($tenant, $data['color'], $data['short_name'] ?? null, $request->file('logo'), (bool) ($data['remove_logo'] ?? false));
        $adjusted = Branding::of($tenant->refresh())->adjusted();

        return back()->with('status', 'Identidade visual salva.'.($adjusted ? ' A cor foi escurecida um pouco para o texto ficar legível nos botões.' : ''));
    }
}
