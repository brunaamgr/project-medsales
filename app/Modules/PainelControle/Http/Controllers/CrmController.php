<?php

namespace App\Modules\PainelControle\Http\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Modules\Entitlements;
use App\Core\Tenancy\Models\Tenant;
use App\Core\Tenancy\TenantContext;
use App\Modules\PainelControle\Crm\Conexao;
use App\Modules\PainelControle\Crm\FalhaKommo;
use App\Modules\PainelControle\Crm\Kommo;
use App\Modules\PainelControle\Models\Lead;
use App\Modules\PainelControle\Models\LeituraCrm;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Plataforma: conexão do cliente com o Kommo (GE1, ADR 0022). O token é gravado cifrado e nunca volta para a tela. */
final class CrmController
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly Entitlements $entitlements,
        private readonly AuditLogger $audit,
        private readonly Kommo $kommo,
    ) {}

    public function edit(Tenant $tenant): View
    {
        return $this->context->run($tenant, function () use ($tenant): View {
            abort_unless($this->entitlements->feature('painelcontrole.painel'), 404);

            return view('painelcontrole::crm.platform', [
                'tenant' => $tenant,
                'conexao' => Conexao::visivel($tenant),
                'temToken' => Conexao::de($tenant) !== null,
                'leitura' => LeituraCrm::query()->first(),
                'leads' => Lead::query()->count(),
            ]);
        });
    }

    public function update(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->context->run($tenant, fn () => abort_unless($this->entitlements->feature('painelcontrole.painel'), 404));

        if ($request->boolean('remover')) {
            Conexao::remover($tenant);
            $this->context->run($tenant, fn () => $this->audit->record('painelcontrole.kommo.removido', $tenant));

            return back()->with('status', 'Kommo desligado para este cliente. Os leads já lidos continuam no painel.');
        }

        $atual = Conexao::de($tenant);
        $codigo = ['nullable', 'integer', 'min:1', 'max:9999999999'];
        $dados = $request->validate([
            // Vira parte do endereço: só letras, números e hífen.
            'conta' => ['required', 'string', 'max:63', 'regex:/\A[a-z0-9]([a-z0-9-]*[a-z0-9])?\z/i'],
            'token' => [$atual === null ? 'required' : 'nullable', 'string', 'min:16', 'max:4000', 'regex:/\A[\x21-\x7E]+\z/'],
            'campo_site' => $codigo,
            'campo_agendamento' => $codigo,
            'etapa_agendada' => $codigo,
        ], ['conta.regex' => 'Escreva só o começo do endereço, sem https:// e sem .kommo.com.'], [
            'conta' => 'conta do Kommo', 'token' => 'token', 'campo_site' => 'código do campo Site?',
            'campo_agendamento' => 'código do campo Data do agendamento', 'etapa_agendada' => 'código da etapa Consulta agendada',
        ]);
        $conta = strtolower($dados['conta']);
        // O token de uma conta não segue para outra sem ser digitado de novo.
        if (! isset($dados['token']) && $conta !== $atual?->conta) {
            throw ValidationException::withMessages(['token' => 'Ao trocar a conta, informe também o token dela.']);
        }

        $codigos = [];
        foreach (Conexao::CODIGOS as $nome) {
            $codigos[$nome] = isset($dados[$nome]) ? (int) $dados[$nome] : null;
        }
        $conexao = new Conexao($conta, $dados['token'] ?? (string) $atual?->token, $codigos);
        try {
            $this->kommo->conferir($conexao);
        } catch (FalhaKommo $e) {
            throw ValidationException::withMessages(['token' => $e->getMessage().' Nada foi salvo.']);
        }
        $conexao->salvar($tenant);
        // Na auditoria vai a conta; o token, nunca.
        $this->context->run($tenant, fn () => $this->audit->record('painelcontrole.kommo.configurado', $tenant, after: ['conta' => $conta, 'chaveTrocada' => isset($dados['token'])] + $codigos));

        return back()->with('status', 'Kommo conectado. Os leads entram na próxima leitura automática, em até 1 hora.');
    }
}
