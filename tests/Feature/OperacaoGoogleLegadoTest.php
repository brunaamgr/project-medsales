<?php

use App\Core\Platform\Models\PlatformAdmin;
use App\Core\Users\Models\User;
use App\Modules\Operacao\Legado\GoogleAgenda;
use App\Modules\Operacao\Models\Legado\Consulta;
use App\Modules\Operacao\Models\Legado\GoogleFila;
use Illuminate\Http\Client\Request as Pedido;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;

// MC11: agenda do Google da cópia da Operação (ADR 0012), com o script do Google simulado.

const SCRIPT_A = 'https://script.google.com/macros/s/AAA/exec';
const SCRIPT_B = 'https://script.google.com/macros/s/BBB/exec';

beforeEach(function () {
    $this->syncAccess();
    [$this->a, $this->b] = [$this->tenant('alfa'), $this->tenant('beta')];
    foreach ([$this->a, $this->b] as $tenant) {
        $this->enableOperacao($tenant, 'mychelle');
    }
    $this->owner = $this->member($this->a, 'tenant_owner');
    $this->in = fn ($tenant, Closure $fn) => $this->context()->run($tenant, $fn);
    $this->as = function ($tenant, $user) {
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->login($tenant, $user);
    };
    $this->api = fn (string $acao, array $dados = [], $tenant = null) => $this->postJson($this->url($tenant ?? $this->a, '/operacao/api'), ['acao' => $acao, 'dados' => $dados]);
    $this->agendar = fn ($tenant = null) => ($this->api)('novaConsulta', ['nome' => 'Rosa Lima', 'idPaciente' => 'P0001', 'dataConsulta' => '2027-02-10', 'horario' => '14:00', 'horarioFim' => '14:45', 'tipoAtendimento' => 'Convênio', 'observacao' => 'traz exames'], $tenant);

    ($this->as)($this->a, $this->owner);
    ($this->api)('cadastrarPaciente', ['nome' => 'Rosa Lima']);
    ($this->api)('setConfig', ['chave' => 'agenda_emails', 'valor' => 'time@clinica.example,dra@clinica.example']);
});

it('sem script configurado nada sai do sistema', function () {
    Http::fake();
    ($this->agendar)()->assertOk();
    Http::assertNothingSent();
    expect(($this->in)($this->a, fn () => [Consulta::query()->sole()->getAttribute('convidados'), GoogleFila::query()->count()]))->toBe([null, 0]);
});

it('consulta nova vira evento com o formato do script do legado; apagar tira o evento', function () {
    GoogleAgenda::salvar($this->a, SCRIPT_A, str_repeat('k', 32));
    Http::fake([SCRIPT_A => Http::sequence()->push(['ok' => true, 'eventId' => 'ev-123', 'titulo' => 'x'])->push(['ok' => true])]);

    ($this->agendar)()->assertOk();
    Http::assertSent(fn (Pedido $p) => $p->url() === SCRIPT_A && $p->data() === [
        'token' => str_repeat('k', 32), 'paciente' => 'Rosa Lima', 'tipo' => 'Convênio', 'data' => '2027-02-10', 'horario' => '14:00',
        'horarioFim' => '14:45', 'observacoes' => 'traz exames', 'local' => '', 'emails' => 'time@clinica.example,dra@clinica.example',
    ]);
    $consulta = ($this->in)($this->a, fn () => Consulta::query()->sole());
    expect($consulta->getAttribute('google_event_id'))->toBe('ev-123')
        ->and(($this->in)($this->a, fn () => GoogleFila::query()->count()))->toBe(0);

    ($this->api)('atualizarAgendamento', ['linha' => $consulta->public_id, 'status' => 'Cancelado'])->assertOk();
    ($this->api)('removerAgendamento', ['linha' => $consulta->public_id])->assertOk();
    Http::assertSent(fn (Pedido $p) => $p->data() === ['token' => str_repeat('k', 32), 'op' => 'excluir', 'eventId' => 'ev-123']);
    Http::assertSentCount(2);
});

it('sem e-mails na aba Agenda não envia, como no legado', function () {
    GoogleAgenda::salvar($this->a, SCRIPT_A, str_repeat('k', 32));
    ($this->api)('setConfig', ['chave' => 'agenda_emails', 'valor' => '']);
    Http::fake();
    ($this->agendar)()->assertOk();
    Http::assertNothingSent();
});

it('Google fora do ar: a consulta fica gravada, o envio fica pendente e o reenvio resolve', function () {
    GoogleAgenda::salvar($this->a, SCRIPT_A, str_repeat('k', 32));
    Http::fake([SCRIPT_A => Http::sequence()->push(['ok' => false, 'motivo' => 'nenhuma agenda acessivel'])->push(['ok' => true, 'eventId' => 'ev-9'])]);

    ($this->agendar)()->assertOk()->assertJson(['id' => 'CONS0001']);
    $fila = ($this->in)($this->a, fn () => GoogleFila::query()->sole());
    expect([$fila->op, $fila->tentativas, $fila->ultimo_erro])->toBe(['criar', 1, 'Google recusou: nenhuma agenda acessivel']);

    Artisan::call('operacao:google-reenviar');
    expect(Artisan::output())->toContain('1 enviado(s), 0 ainda pendente(s)')
        ->and(($this->in)($this->a, fn () => [GoogleFila::query()->count(), Consulta::query()->sole()->getAttribute('google_event_id')]))->toBe([0, 'ev-9']);
});

it('cada cliente usa o próprio script e a própria chave', function () {
    GoogleAgenda::salvar($this->a, SCRIPT_A, str_repeat('a', 32));
    GoogleAgenda::salvar($this->b, SCRIPT_B, str_repeat('b', 32));
    Http::fake(['*' => Http::response(['ok' => true, 'eventId' => 'ev'])]);

    ($this->agendar)()->assertOk();
    ($this->as)($this->b, $this->member($this->b, 'tenant_owner'));
    ($this->api)('cadastrarPaciente', ['nome' => 'Rosa Lima'], $this->b);
    ($this->api)('setConfig', ['chave' => 'agenda_emails', 'valor' => 'beta@clinica.example'], $this->b);
    ($this->agendar)($this->b)->assertOk();

    Http::assertSent(fn (Pedido $p) => $p->url() === SCRIPT_A && $p['token'] === str_repeat('a', 32) && $p['emails'] === 'time@clinica.example,dra@clinica.example');
    Http::assertSent(fn (Pedido $p) => $p->url() === SCRIPT_B && $p['token'] === str_repeat('b', 32) && $p['emails'] === 'beta@clinica.example');
});

it('plataforma: grava o endereço e a chave criptografada, só do script do Google, e nunca mostra a chave', function () {
    $admin = User::factory()->create();
    PlatformAdmin::query()->create(['user_id' => $admin->id, 'status' => 'active']);
    $this->app['auth']->forgetGuards();
    $this->flushSession();
    $this->post('http://admin.localhost/login', ['login' => $admin->email, 'password' => 'senha-de-teste-123']);
    $rota = fn () => 'http://admin.localhost/clientes/'.$this->a->public_id.'/operacao/google';

    $this->put($rota(), ['url' => 'https://exemplo.com/exec', 'token' => str_repeat('x', 32)])->assertSessionHasErrors('url');
    $this->put($rota(), ['url' => SCRIPT_A])->assertSessionHasErrors('token');
    $this->put($rota(), ['url' => SCRIPT_A, 'token' => str_repeat('s', 32)])->assertSessionHasNoErrors();

    $this->a->refresh();
    expect(json_encode($this->a->settings))->not->toContain(str_repeat('s', 32))
        ->and(GoogleAgenda::config($this->a))->toBe(['url' => SCRIPT_A, 'token' => str_repeat('s', 32)]);
    $this->get($rota())->assertOk()->assertSee(SCRIPT_A)->assertDontSee(str_repeat('s', 32))->assertSee('deixe em branco para manter');

    // Trocar só o endereço mantém a chave; desligar apaga.
    $this->put($rota(), ['url' => SCRIPT_B, 'token' => ''])->assertSessionHasNoErrors();
    expect(GoogleAgenda::config($this->a->refresh()))->toBe(['url' => SCRIPT_B, 'token' => str_repeat('s', 32)]);
    $this->put($rota(), ['remover' => '1']);
    expect(GoogleAgenda::config($this->a->refresh()))->toBeNull();
});
