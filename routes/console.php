<?php

use App\Core\Modules\Entitlements;
use App\Core\Tenancy\Models\Tenant;
use App\Core\Tenancy\TenantContext;
use App\Modules\Operacao\Legado\AcaoRecusada;
use App\Modules\Operacao\Legado\GoogleAgenda;
use App\Modules\Operacao\Models\Legado\GoogleFila;
use App\Modules\Operacao\Pinhabel\Legado\GoogleAgenda as GoogleAgendaPinhabel;
use App\Modules\Operacao\Pinhabel\Models\GoogleFila as GoogleFilaPinhabel;
use App\Modules\PainelControle\Crm\Conexao;
use App\Modules\PainelControle\Crm\FalhaKommo;
use App\Modules\PainelControle\Crm\Kommo;
use App\Modules\PreAnamnese\Anexos;
use App\Modules\PreAnamnese\Models\Versao;
use App\Modules\PreAnamnese\Perguntas;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// MC11 (ADR 0012): reenvia para a agenda do Google o que falhou na hora. Roda e termina (sem worker).
Artisan::command('operacao:google-reenviar', function (TenantContext $context, GoogleAgenda $agenda) {
    $enviados = 0;
    $falhas = 0;
    foreach (Tenant::query()->get() as $tenant) {
        if (GoogleAgenda::config($tenant) === null) {
            continue;
        }
        $context->run($tenant, function () use ($agenda, &$enviados, &$falhas): void {
            foreach (GoogleFila::query()->where('tentativas', '<', GoogleFila::MAX_TENTATIVAS)->orderBy('id')->limit(50)->get() as $item) {
                $agenda->processar($item) ? $enviados++ : $falhas++;
            }
        });
    }
    $this->info("Agenda do Google: {$enviados} enviado(s), {$falhas} ainda pendente(s).");
})->purpose('Reenvia para a agenda do Google os envios que falharam');

Schedule::command('operacao:google-reenviar')->everyFiveMinutes()->withoutOverlapping();

// PB11 (ADR 0016): reenvia para o Google Agenda da Pinhabel o que falhou na hora. Roda e termina (sem worker).
Artisan::command('operacao-pinhabel:google-reenviar', function (TenantContext $context, GoogleAgendaPinhabel $agenda) {
    $enviados = 0;
    $falhas = 0;
    foreach (Tenant::query()->get() as $tenant) {
        if (GoogleAgendaPinhabel::config($tenant) === null) {
            continue;
        }
        $context->run($tenant, function () use ($agenda, &$enviados, &$falhas): void {
            foreach (GoogleFilaPinhabel::query()->where('tentativas', '<', GoogleFilaPinhabel::MAX_TENTATIVAS)->orderBy('id')->limit(50)->get() as $item) {
                ($agenda->processar($item)['ok'] ?? false) === true ? $enviados++ : $falhas++;
            }
        });
    }
    $this->info("Google Agenda (Pinhabel): {$enviados} enviado(s), {$falhas} ainda pendente(s).");
})->purpose('Reenvia para o Google Agenda da Pinhabel os envios que falharam');

Schedule::command('operacao-pinhabel:google-reenviar')->everyFiveMinutes()->withoutOverlapping();

// GE1 (ADR 0022): lê os leads do Kommo de cada cliente conectado. Só leitura no Kommo. Roda e termina (sem worker).
Artisan::command('painelcontrole:crm-ler {cliente? : slug do cliente; sem ele, todos}', function (TenantContext $context, Entitlements $entitlements, Kommo $kommo) {
    $falhas = 0;
    $slug = $this->argument('cliente');
    foreach (Tenant::query()->when($slug !== null, fn ($q) => $q->where('slug', $slug))->get() as $tenant) {
        $conexao = Conexao::de($tenant);
        if ($conexao === null) {
            continue;
        }
        $context->run($tenant, function () use ($tenant, $conexao, $entitlements, $kommo, &$falhas): void {
            if (! $entitlements->feature('painelcontrole.painel')) {
                return;
            }
            try {
                $this->info("{$tenant->slug}: {$kommo->sincronizar($conexao)} lead(s).");
            } catch (FalhaKommo $e) {
                $falhas++;
                $this->error("{$tenant->slug}: {$e->getMessage()}");
            }
        });
    }

    return $falhas > 0 ? 1 : 0;
})->purpose('Lê os leads do Kommo para a Análise CRM');

Schedule::command('painelcontrole:crm-ler')->hourlyAt(7)->withoutOverlapping();

// PN01 (ADR 0014): apaga anexos da pré-anamnese que subiram e não entraram em nenhuma resposta. Roda e termina.
Artisan::command('operacao:preanamnese-limpar {--horas=24}', function (TenantContext $context, Anexos $anexos) {
    $apagados = 0;
    foreach (Tenant::query()->get() as $tenant) {
        $context->run($tenant, function () use ($anexos, &$apagados): void {
            $apagados += $anexos->limparSoltos(max(1, (int) $this->option('horas')));
        });
    }
    $this->info("Pré-anamnese: {$apagados} anexo(s) solto(s) apagado(s).");
})->purpose('Apaga os anexos da pré-anamnese que não entraram em nenhuma resposta');

Schedule::command('operacao:preanamnese-limpar')->dailyAt('03:30')->withoutOverlapping();

// PN01: grava as perguntas da pré-anamnese de um cliente a partir de um JSON (nova versão; as antigas ficam).
Artisan::command('operacao:preanamnese-importar {tenant : slug do cliente} {arquivo : caminho do JSON}', function (TenantContext $context) {
    $tenant = Tenant::query()->where('slug', $this->argument('tenant'))->first();
    if ($tenant === null) {
        $this->error('Cliente não encontrado.');

        return 1;
    }
    $conteudo = is_file($this->argument('arquivo')) ? file_get_contents($this->argument('arquivo')) : false;
    try {
        $dados = Perguntas::conferirParaSalvar(json_decode((string) $conteudo, true));
    } catch (AcaoRecusada $e) {
        $this->error($e->getMessage());

        return 1;
    }
    $numero = $context->run($tenant, function () use ($dados): int {
        $numero = (int) Versao::query()->max('numero') + 1;
        Versao::query()->create(['numero' => $numero, 'dados' => $dados]);

        return $numero;
    });
    $this->info("Perguntas gravadas: versão {$numero}.");

    return 0;
})->purpose('Grava as perguntas da pré-anamnese de um cliente a partir de um JSON');
