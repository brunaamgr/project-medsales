<?php

use App\Core\Platform\Models\PlatformAdmin;
use App\Core\Users\Models\User;
use App\Modules\PainelControle\Models\LeituraAds;
use App\Modules\PainelControle\Trafego\ContaGoogle;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as Pedido;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;

// GE2 (ADR 0022): planilha do Google Ads na Análise de Tráfego, com o Google simulado e uma chave gerada na hora.

const PLANILHA_ADS = 'planilha-inventada-0123456789';

function chaveDeTeste(): string
{
    static $chave = null;
    if ($chave === null) {
        // No Windows o PHP não acha sozinho a configuração do OpenSSL.
        $cnf = dirname(PHP_BINARY).'/extras/ssl/openssl.cnf';
        $opcoes = ['private_key_bits' => 2048] + (is_file($cnf) ? ['config' => $cnf] : []);
        $par = openssl_pkey_new($opcoes);
        openssl_pkey_export($par, $chave, null, $opcoes);
    }

    return $chave;
}

beforeEach(function () {
    $this->syncAccess();
    [$this->a, $this->b] = [$this->tenant('alfa'), $this->tenant('beta')];
    foreach ([$this->a, $this->b] as $t) {
        $this->enable($t, 'operacao', ['pinhabel_painel']);
        $this->enableExternos($t, 'painelcontrole');
    }
    $this->email = 'leitor@teste.iam.gserviceaccount.com';
    $this->arquivo = json_encode(['type' => 'service_account', 'client_email' => $this->email, 'private_key' => chaveDeTeste()]);
    $this->google = function (array $abas, int $token = 200): void {
        Http::swap(new Factory);
        Http::fake(function (Pedido $p) use ($abas, $token) {
            if ($p->url() === 'https://oauth2.googleapis.com/token') {
                return Http::response($token === 200 ? ['access_token' => 'acesso-de-teste'] : ['error' => 'segredo'], $token);
            }
            $aba = strtok(basename(rawurldecode($p->url())), '!');

            return is_int($abas[$aba] ?? 400) ? Http::response(['error' => 'segredo'], $abas[$aba] ?? 400) : Http::response(['values' => $abas[$aba]]);
        });
    };
    $this->abas = [
        // Colunas fora de ordem de propósito: vale o nome da primeira linha. Linha sem mês é ignorada.
        'meses' => [['mes', 'cliques', 'investimento', 'impressoes', 'conversoes'], ['2026-11', '229', '1500,55', '1.349'], ['2026-12', '10', '1.234,50', '80', '2'], ['total', '239', '2735', '1429']],
        'termos_pesquisa' => [['termo', 'cliques', 'impressoes', 'ctr'], ['médico de coluna', '62', '490', '0.3448'], ['', '1', '1', '1']],
    ];
    $this->lido = fn ($t) => $this->context()->run($t, fn () => LeituraAds::query()->first());
});

it('lê as duas abas com as regras do legado, só com acesso de leitura', function () {
    (new ContaGoogle($this->email, chaveDeTeste(), PLANILHA_ADS))->salvar($this->a);
    ($this->google)($this->abas);

    expect(Artisan::call('painelcontrole:ads-ler'))->toBe(0);
    $lido = ($this->lido)($this->a);
    expect($lido->meses)->toEqual([
        ['mes' => '2026-11', 'nome' => 'Novembro/2026', 'investimento' => 1500.55, 'impressoes' => 1349, 'cliques' => 229],
        ['mes' => '2026-12', 'nome' => 'Dezembro/2026', 'investimento' => 1234.5, 'impressoes' => 80, 'cliques' => 10],
    ])->and($lido->termos)->toEqual([['termo' => 'médico de coluna', 'cliques' => 62, 'impressoes' => 490, 'ctr' => 0.3448]])
        ->and(($this->lido)($this->b))->toBeNull();

    // O pedido de acesso vai assinado pela chave e pede só leitura.
    Http::assertSent(function (Pedido $p): bool {
        if ($p->url() !== 'https://oauth2.googleapis.com/token') {
            return false;
        }
        [$cabeca, $corpo, $assinatura] = explode('.', $p['assertion']);
        $bruto = fn (string $s): string => base64_decode(strtr($s, '-_', '+/'));
        $publica = openssl_pkey_get_details(openssl_pkey_get_private(chaveDeTeste()))['key'];
        $pedido = json_decode($bruto($corpo), true);

        return openssl_verify("{$cabeca}.{$corpo}", $bruto($assinatura), $publica, OPENSSL_ALGO_SHA256) === 1
            && $pedido['scope'] === 'https://www.googleapis.com/auth/spreadsheets.readonly' && $pedido['iss'] === 'leitor@teste.iam.gserviceaccount.com';
    });
    Http::assertNotSent(fn (Pedido $p): bool => str_contains($p->url(), 'sheets.') && ($p->method() !== 'GET' || ! $p->hasHeader('Authorization', 'Bearer acesso-de-teste')));
});

it('quando a leitura falha, mantém os números e explica o motivo sem repetir a resposta do Google', function (array $abas, int $token, string $motivo) {
    (new ContaGoogle($this->email, chaveDeTeste(), PLANILHA_ADS))->salvar($this->a);
    ($this->google)($this->abas);
    Artisan::call('painelcontrole:ads-ler');
    ($this->google)($abas + $this->abas, $token);

    expect(Artisan::call('painelcontrole:ads-ler', ['cliente' => 'alfa']))->toBe(1);
    $lido = ($this->lido)($this->a);
    expect($lido->erro)->toContain($motivo)->not->toContain('segredo')->and($lido->meses)->toHaveCount(2)->and($lido->lido_em)->not->toBeNull();
})->with([
    'chave recusada' => [[], 400, 'recusou a chave'],
    'planilha não compartilhada' => [['meses' => 403], 200, 'leitor@teste.iam.gserviceaccount.com'],
    'aba que não existe' => [['termos_pesquisa' => 400], 200, 'termos_pesquisa'],
    'planilha vazia' => [['meses' => [['mes']]], 200, 'vazia'],
]);

it('a plataforma conecta, guarda a chave cifrada, não a mostra e só salva o que o Google confirma', function () {
    $admin = User::factory()->create();
    PlatformAdmin::query()->create(['user_id' => $admin->id, 'status' => 'active']);
    $base = "http://admin.localhost/clientes/{$this->a->public_id}/painelcontrole";
    $this->put("$base/google-ads", [])->assertRedirect();
    $this->post('http://admin.localhost/login', ['login' => $admin->email, 'password' => 'senha-de-teste-123']);
    $conta = fn () => ContaGoogle::de($this->a->fresh());
    $ok = ['planilha' => 'https://docs.google.com/spreadsheets/d/'.PLANILHA_ADS.'/edit#gid=0', 'conta_google' => $this->arquivo];

    ($this->google)($this->abas);
    foreach (['https://evil.example/spreadsheets/d/'.PLANILHA_ADS, '../'.PLANILHA_ADS, 'curta'] as $planilha) {
        $this->put("$base/google-ads", ['planilha' => $planilha] + $ok)->assertSessionHasErrors('planilha');
    }
    foreach (['nada', '{}', json_encode(['client_email' => $this->email, 'private_key' => 'x'])] as $arquivo) {
        $this->put("$base/google-ads", ['conta_google' => $arquivo] + $ok)->assertSessionHasErrors('conta_google');
    }
    Http::assertNothingSent();
    // A chave digitada não fica guardada na sessão quando o formulário volta com erro.
    expect(session()->getOldInput('conta_google'))->toBeNull();

    ($this->google)(['meses' => 403]);
    $this->put("$base/google-ads", $ok)->assertSessionHasErrors('planilha');
    expect($conta())->toBeNull();

    ($this->google)($this->abas);
    $this->put("$base/google-ads", $ok)->assertSessionHasNoErrors();
    expect($conta())->toEqual(new ContaGoogle($this->email, chaveDeTeste(), PLANILHA_ADS))
        ->and(json_encode($this->a->fresh()->settings))->not->toContain('PRIVATE KEY')
        ->and(($this->lido)($this->a)->meses)->toHaveCount(2);
    $this->get("$base/kommo")->assertOk()->assertSee($this->email)->assertSee(PLANILHA_ADS)->assertDontSee('PRIVATE KEY');

    // Em branco, a chave atual continua.
    $this->put("$base/google-ads", ['planilha' => PLANILHA_ADS.'-b', 'conta_google' => ''])->assertSessionHasNoErrors();
    expect($conta()->planilha)->toBe(PLANILHA_ADS.'-b')->and($conta()->chave)->toBe(chaveDeTeste());
    $this->put("$base/google-ads", ['remover' => '1'])->assertSessionHasNoErrors();
    expect($conta())->toBeNull();
});
