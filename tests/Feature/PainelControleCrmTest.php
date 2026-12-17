<?php

use App\Core\Platform\Models\PlatformAdmin;
use App\Core\Users\Models\User;
use App\Modules\PainelControle\Crm\Conexao;
use App\Modules\PainelControle\Models\Lead;
use App\Modules\PainelControle\Models\LeituraAds;
use App\Modules\PainelControle\Models\LeituraCrm;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as Pedido;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

// GE1 (ADR 0022): leads do Kommo na Análise CRM, com o Kommo simulado. Nada é gravado no Kommo.

const TOKEN_KOMMO = 'token-de-teste-0123456789';

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-16 12:00', 'UTC'));
    Sleep::fake();
    $this->syncAccess();
    [$this->a, $this->b] = [$this->tenant('alfa'), $this->tenant('beta')];
    foreach ([$this->a, $this->b] as $t) {
        $this->enable($t, 'operacao', ['pinhabel_painel']);
        $this->enableExternos($t, 'painelcontrole');
    }
    $this->conectar = fn ($tenant, string $conta = 'clinica-alfa') => (new Conexao($conta, TOKEN_KOMMO, ['campo_site' => 11, 'campo_agendamento' => 22, 'etapa_agendada' => 502]))->salvar($tenant);
    $this->em = fn ($tenant, Closure $fn) => $this->context()->run($tenant, $fn);
    $this->lead = fn (int $id, array $extra = []): array => $extra + [
        'id' => $id, 'name' => 'Nome Inventado', 'pipeline_id' => 1, 'status_id' => 501,
        'created_at' => 1796000000, 'updated_at' => 1796100000, 'custom_fields_values' => null, '_embedded' => ['tags' => []],
    ];
    $this->funis = ['_embedded' => ['pipelines' => [
        // Fora de ordem de propósito: vale o "sort". 143 existe nos dois funis com nomes diferentes.
        ['id' => 1, 'name' => 'COMERCIAL', '_embedded' => ['statuses' => [['id' => 143, 'name' => 'Venda perdida', 'sort' => 30], ['id' => 501, 'name' => 'Contato inicial', 'sort' => 10], ['id' => 502, 'name' => 'CONSULTA AGENDADA', 'sort' => 20]]]],
        ['id' => 2, 'name' => 'RESGATES', '_embedded' => ['statuses' => [['id' => 143, 'name' => 'Perdido', 'sort' => 10]]]],
    ]]];
    // Kommo simulado: $leads e $eventos são listas de páginas.
    $this->kommo = fn (array $leads, array $eventos = []) => Http::fake(function (Pedido $p) use ($leads, $eventos) {
        $caminho = parse_url($p->url(), PHP_URL_PATH);
        if ($caminho === '/api/v4/leads/pipelines') {
            return Http::response($this->funis);
        }
        $nome = basename((string) $caminho);
        $paginas = $nome === 'leads' ? $leads : $eventos;
        $n = (int) $p['page'];
        if (! isset($paginas[$n - 1])) {
            return Http::response('', 204);
        }

        return Http::response(['_embedded' => [$nome => $paginas[$n - 1]], '_links' => isset($paginas[$n]) ? ['next' => ['href' => 'x']] : []]);
    });
});

afterEach(fn () => Carbon::setTestNow());

it('lê todas as páginas com as regras do legado e não guarda nome nem telefone', function () {
    ($this->conectar)($this->a);
    ($this->kommo)([
        [
            ($this->lead)(1, ['custom_fields_values' => [['field_id' => 11, 'values' => [['value' => 'Sim']]], ['field_id' => 22, 'values' => [['value' => 1795000000]]]], '_embedded' => ['tags' => [['name' => 'Mounjaro']]]]),
            ($this->lead)(2, ['status_id' => 502]),
        ],
        [($this->lead)(3, ['pipeline_id' => 2, 'status_id' => 143])],
    ], [[
        // O lead 1 tem o campo: a etapa não vale. No 2 vale a entrada mais recente na etapa agendada.
        ['entity_id' => 1, 'created_at' => 1795500000, 'value_after' => [['lead_status' => ['id' => 502]]]],
        ['entity_id' => 2, 'created_at' => 1795600000, 'value_after' => [['lead_status' => ['id' => 502]]]],
        ['entity_id' => 2, 'created_at' => 1795700000, 'value_after' => [['lead_status' => ['id' => 502]]]],
        ['entity_id' => 2, 'created_at' => 1795800000, 'value_after' => [['lead_status' => ['id' => 143]]]],
    ]]);

    expect(Artisan::call('painelcontrole:crm-ler'))->toBe(0);
    ($this->em)($this->a, function (): void {
        $leads = Lead::query()->orderBy('kommo_id')->get();
        expect($leads->pluck('etapa')->all())->toBe(['Contato inicial', 'CONSULTA AGENDADA', 'Perdido'])
            ->and($leads->pluck('funil')->all())->toBe(['COMERCIAL', 'COMERCIAL', 'RESGATES'])
            ->and($leads->map(fn (Lead $l) => $l->data_agendamento?->getTimestamp())->all())->toBe([1795000000, 1795700000, null])
            ->and($leads[0]->site_sim)->toBeTrue()->and($leads[1]->site_sim)->toBeNull()->and($leads[0]->tags)->toBe(['Mounjaro'])
            ->and(json_encode($leads->toArray()))->not->toContain('Inventado')
            ->and(LeituraCrm::query()->sole()->funis_etapas)->toBe(['COMERCIAL' => ['Contato inicial', 'CONSULTA AGENDADA', 'Venda perdida'], 'RESGATES' => ['Perdido']]);
    });
    Http::assertSent(fn (Pedido $p) => $p->hasHeader('Authorization', 'Bearer '.TOKEN_KOMMO) && str_starts_with($p->url(), 'https://clinica-alfa.kommo.com/api/v4/'));
    Http::assertNotSent(fn (Pedido $p) => $p->method() !== 'GET');
});

it('a releitura atualiza, tira o que saiu do Kommo e mantém tudo quando falha ou vem vazia', function () {
    ($this->conectar)($this->a);
    ($this->kommo)([[($this->lead)(1), ($this->lead)(2)]]);
    Artisan::call('painelcontrole:crm-ler');

    Http::swap(new Factory);
    ($this->kommo)([[($this->lead)(1, ['status_id' => 143]), ($this->lead)(9)]]);
    Artisan::call('painelcontrole:crm-ler');
    $ids = fn () => ($this->em)($this->a, fn () => Lead::query()->orderBy('kommo_id')->pluck('etapa', 'kommo_id')->all());
    expect($ids())->toBe([1 => 'Venda perdida', 9 => 'Contato inicial']);

    foreach ([fn () => ($this->kommo)([[]]), fn () => Http::fake(['*' => Http::response(['detail' => 'segredo'], 401)]), fn () => Http::fake(['*' => Http::response('', 500)])] as $falhar) {
        Http::swap(new Factory);
        $falhar();
        expect(Artisan::call('painelcontrole:crm-ler'))->toBe(1)->and($ids())->toHaveCount(2);
    }
    $leitura = ($this->em)($this->a, fn () => LeituraCrm::query()->sole());
    expect($leitura->erro)->toContain('500')->and($leitura->lido_em)->not->toBeNull();
});

it('a tela recebe só o que usa, avisa quando não há conexão e não mistura clientes', function () {
    $this->login($this->a, $this->member($this->a, 'tenant_owner'));
    $dados = fn ($t) => $this->getJson($this->url($t, '/painel-controle/dados/crm'));
    $dados($this->a)->assertOk()->assertJsonPath('conectado', false)->assertJsonCount(0, 'leads');

    ($this->conectar)($this->a);
    ($this->kommo)([[($this->lead)(1)]]);
    Artisan::call('painelcontrole:crm-ler', ['cliente' => 'alfa']);
    $r = $dados($this->a)->assertOk()->assertJsonPath('conectado', true)->assertJsonPath('falhou', false)->assertJsonPath('atualizado_em', '2026-12-16T12:00:00Z');
    expect(array_keys($r->json('leads.0')))->toBe(['funil', 'etapa', 'data_criada', 'data_modificada', 'data_agendamento'])
        ->and((string) $r->getContent())->not->toContain('Inventado');

    $this->flushSession();
    $this->login($this->b, $this->member($this->b, 'tenant_owner'));
    $dados($this->b)->assertOk()->assertJsonCount(0, 'leads')->assertJsonPath('conectado', false);
    $this->flushSession();
    $this->login($this->a, $this->member($this->a, 'reception'));
    $dados($this->a)->assertForbidden();
});

it('o tráfego junta o Google Ads com os leads do site, só do próprio cliente', function () {
    $this->login($this->a, $this->member($this->a, 'tenant_owner'));
    $url = fn ($t) => $this->url($t, '/painel-controle/dados/trafego');
    $this->getJson($url($this->a))->assertOk()->assertJsonPath('conectado', false)->assertJsonPath('crm_conectado', false)->assertJsonCount(0, 'meses');

    ($this->conectar)($this->a);
    ($this->kommo)([[
        ($this->lead)(1, ['custom_fields_values' => [['field_id' => 11, 'values' => [['value' => 'Sim']]]], '_embedded' => ['tags' => [['name' => 'Mounjaro']]]]),
        ($this->lead)(2, ['custom_fields_values' => [['field_id' => 11, 'values' => [['value' => 'Não']]]]]),
        ($this->lead)(3),
    ]]);
    Artisan::call('painelcontrole:crm-ler');
    $mes = ['mes' => '2026-12', 'nome' => 'Dezembro/2026', 'investimento' => 1500.5, 'impressoes' => 1349, 'cliques' => 229];
    ($this->em)($this->a, fn () => LeituraAds::query()->create(['meses' => [$mes], 'termos' => [['termo' => 'médico de coluna', 'cliques' => 3, 'impressoes' => 10, 'ctr' => 0.3]], 'lido_em' => now()]));

    $r = $this->getJson($url($this->a))->assertOk()->assertJsonPath('conectado', true)->assertJsonPath('crm_conectado', true)
        ->assertJsonPath('meses.0', $mes)->assertJsonPath('termos_pesquisa.0.cliques', 3)->assertJsonCount(1, 'leads')->assertJsonPath('leads.0.tags', ['Mounjaro']);
    expect((string) $r->getContent())->not->toContain('Inventado');

    $this->flushSession();
    $this->login($this->b, $this->member($this->b, 'tenant_owner'));
    $this->getJson($url($this->b))->assertOk()->assertJsonPath('conectado', false)->assertJsonCount(0, 'leads')->assertJsonCount(0, 'meses');
    $this->flushSession();
    $this->login($this->a, $this->member($this->a, 'reception'));
    $this->getJson($url($this->a))->assertForbidden();
});

it('a plataforma conecta, guarda o token cifrado, não o mostra e só aceita o que o Kommo confirma', function () {
    $admin = User::factory()->create();
    PlatformAdmin::query()->create(['user_id' => $admin->id, 'status' => 'active']);
    $url = "http://admin.localhost/clientes/{$this->a->public_id}/painelcontrole/kommo";
    // Sem entrar na plataforma ninguém chega aqui.
    $this->put($url, [])->assertRedirect();
    $this->post('http://admin.localhost/login', ['login' => $admin->email, 'password' => 'senha-de-teste-123']);
    ($this->kommo)([]);
    $ok = ['conta' => 'Clinica-Alfa', 'token' => TOKEN_KOMMO, 'campo_site' => '11', 'campo_agendamento' => '22', 'etapa_agendada' => '502'];

    foreach (['evil.example/x', 'a.b', 'a@b', 'https://a'] as $conta) {
        $this->put($url, ['conta' => $conta] + $ok)->assertSessionHasErrors('conta');
    }
    Http::assertNothingSent();

    $this->put($url, $ok)->assertSessionHasNoErrors();
    $tenant = $this->a->fresh();
    expect(json_encode($tenant->settings))->not->toContain(TOKEN_KOMMO)
        ->and(Conexao::de($tenant))->toEqual(new Conexao('clinica-alfa', TOKEN_KOMMO, ['campo_site' => 11, 'campo_agendamento' => 22, 'etapa_agendada' => 502]));
    $this->get($url)->assertOk()->assertSee('clinica-alfa')->assertDontSee(TOKEN_KOMMO);

    // Trocar a conta sem o token mandaria o token de uma para a outra.
    $this->put($url, ['conta' => 'outra', 'token' => ''] + $ok)->assertSessionHasErrors('token');
    // Sem token novo, o atual continua.
    $this->put($url, ['token' => '', 'campo_site' => ''] + $ok)->assertSessionHasNoErrors();
    expect(Conexao::de($this->a->fresh())?->token)->toBe(TOKEN_KOMMO)->and(Conexao::de($this->a->fresh())?->codigos['campo_site'])->toBeNull();

    Http::swap(new Factory);
    Http::fake(['*' => Http::response([], 401)]);
    $this->put($url, ['token' => 'token-recusado-000000'] + $ok)->assertSessionHasErrors('token');
    expect(Conexao::de($this->a->fresh())?->token)->toBe(TOKEN_KOMMO);

    $this->put($url, ['remover' => '1'])->assertSessionHasNoErrors();
    expect(Conexao::de($this->a->fresh()))->toBeNull();
});
