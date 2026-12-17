<?php

namespace App\Modules\PainelControle\Http\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Modules\Entitlements;
use App\Core\Tenancy\Models\Tenant;
use App\Core\Tenancy\TenantContext;
use App\Modules\PainelControle\Crm\Conexao;
use App\Modules\PainelControle\Crm\Kommo;
use App\Modules\PainelControle\FalhaLeitura;
use App\Modules\PainelControle\Models\Lead;
use App\Modules\PainelControle\Models\LeituraAds;
use App\Modules\PainelControle\Models\LeituraCrm;
use App\Modules\PainelControle\Trafego\ContaGoogle;
use App\Modules\PainelControle\Trafego\GoogleAds;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Plataforma: conexões do cliente com o Kommo e o Google Ads (GE1 e GE2, ADR 0022). Token e chave são gravados cifrados e nunca voltam para a tela. */
final class CrmController
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly Entitlements $entitlements,
        private readonly AuditLogger $audit,
        private readonly Kommo $kommo,
        private readonly GoogleAds $google,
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
                'google' => ContaGoogle::de($tenant),
                'ads' => LeituraAds::query()->first(),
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
        } catch (FalhaLeitura $e) {
            throw ValidationException::withMessages(['token' => $e->getMessage().' Nada foi salvo.']);
        }
        $conexao->salvar($tenant);
        // Na auditoria vai a conta; o token, nunca.
        $this->context->run($tenant, fn () => $this->audit->record('painelcontrole.kommo.configurado', $tenant, after: ['conta' => $conta, 'chaveTrocada' => isset($dados['token'])] + $codigos));

        return back()->with('status', 'Kommo conectado. Os leads entram na próxima leitura automática, em até 1 hora.');
    }

    public function google(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->context->run($tenant, fn () => abort_unless($this->entitlements->feature('painelcontrole.painel'), 404));

        if ($request->boolean('remover')) {
            ContaGoogle::remover($tenant);
            $this->context->run($tenant, fn () => $this->audit->record('painelcontrole.google_ads.removido', $tenant));

            return back()->with('status', 'Google Ads desligado para este cliente. Os números já lidos continuam no painel.');
        }

        $atual = ContaGoogle::de($tenant);
        $dados = $request->validate([
            'planilha' => ['required', 'string', 'max:300'],
            'conta_google' => [$atual === null ? 'required' : 'nullable', 'string', 'max:10000'],
        ], [], ['planilha' => 'planilha', 'conta_google' => 'chave da conta de serviço']);

        $planilha = ContaGoogle::codigoDaPlanilha($dados['planilha'])
            ?? throw ValidationException::withMessages(['planilha' => 'Cole o endereço da planilha, que começa com https://docs.google.com/spreadsheets/d/.']);
        $conta = isset($dados['conta_google'])
            ? ContaGoogle::doArquivo($dados['conta_google'], $planilha)
            : new ContaGoogle((string) $atual?->email, (string) $atual?->chave, $planilha);
        if ($conta === null) {
            throw ValidationException::withMessages(['conta_google' => 'Cole o conteúdo inteiro do arquivo JSON da conta de serviço do Google.']);
        }

        try {
            $meses = $this->context->run($tenant, fn (): int => $this->google->sincronizar($conta));
        } catch (FalhaLeitura $e) {
            throw ValidationException::withMessages(['planilha' => $e->getMessage().' A conexão não foi salva.']);
        }
        $conta->salvar($tenant);
        // Na auditoria vai a planilha; a chave, nunca.
        $this->context->run($tenant, fn () => $this->audit->record('painelcontrole.google_ads.configurado', $tenant, after: ['planilha' => $planilha, 'chaveTrocada' => isset($dados['conta_google'])]));

        return back()->with('status', "Google Ads conectado: {$meses} mês(es) lido(s).");
    }
}
