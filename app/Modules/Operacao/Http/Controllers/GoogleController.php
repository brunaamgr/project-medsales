<?php

namespace App\Modules\Operacao\Http\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Modules\Entitlements;
use App\Core\Tenancy\Models\Tenant;
use App\Core\Tenancy\TenantContext;
use App\Modules\Operacao\Legado\GoogleAgenda;
use App\Modules\Operacao\Models\Legado\GoogleFila;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Plataforma: endereço e chave do script do Google de cada cliente (MC11, ADR 0012).
 * A chave é gravada criptografada e nunca volta para a tela.
 */
final class GoogleController
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly Entitlements $entitlements,
        private readonly AuditLogger $audit,
    ) {}

    public function edit(Tenant $tenant): View
    {
        return $this->context->run($tenant, function () use ($tenant): View {
            abort_unless($this->entitlements->feature('operacao.painel'), 404);

            return view('operacao::google.platform', [
                'tenant' => $tenant,
                'url' => GoogleAgenda::url($tenant),
                'temChave' => GoogleAgenda::config($tenant) !== null,
                'pendentes' => GoogleFila::query()->count(),
                'erro' => GoogleFila::query()->latest('updated_at')->value('ultimo_erro'),
            ]);
        });
    }

    public function update(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->context->run($tenant, fn () => abort_unless($this->entitlements->feature('operacao.painel'), 404));

        if ($request->boolean('remover')) {
            GoogleAgenda::salvar($tenant, null, null);
            $this->context->run($tenant, fn () => $this->audit->record('operacao.google.removido', $tenant));

            return back()->with('status', 'Agenda do Google desligada para este cliente.');
        }

        $dados = $request->validate([
            'url' => ['required', 'string', 'max:500', 'url:https'],
            'token' => [GoogleAgenda::url($tenant) === null ? 'required' : 'nullable', 'string', 'min:16', 'max:200'],
        ], [], ['url' => 'endereço do script', 'token' => 'chave']);

        $host = strtolower((string) parse_url($dados['url'], PHP_URL_HOST));
        if (! in_array($host, config()->array('services.operacao_google.hosts'), true)) {
            throw ValidationException::withMessages(['url' => 'O endereço precisa ser do script do Google (script.google.com).']);
        }

        GoogleAgenda::salvar($tenant, $dados['url'], $dados['token'] ?? null);
        // Na auditoria vai o endereço; a chave, nunca.
        $this->context->run($tenant, fn () => $this->audit->record('operacao.google.configurado', $tenant, after: ['url' => $dados['url'], 'chaveTrocada' => isset($dados['token'])]));

        return back()->with('status', 'Agenda do Google configurada.');
    }
}
