<?php

use App\Core\Platform\Models\PlatformAdmin;
use App\Core\Users\Models\User;
use App\Modules\Operacao\Pinhabel\Legado\GoogleAgenda;
use App\Modules\Operacao\Pinhabel\Models\AgendaCirurgica;
use App\Modules\Operacao\Pinhabel\Models\GoogleFila;
use Illuminate\Http\Client\Request as Pedido;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;

// PB11 (ADR 0016): Google Agenda da Operação da Pinhabel, com o script do Google simulado.

const PIN_SCRIPT_A = 'https://script.google.com/macros/s/PIN-A/exec';
const PIN_SCRIPT_B = 'https://script.google.com/macros/s/PIN-B/exec';

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-07 10:00', 'America/Sao_Paulo'));
    $this->syncAccess();
    [$this->a, $this->b] = [$this->tenant('alfa'), $this->tenant('beta')];
    $this->enableOperacao($this->a, 'pinhabel');
    $this->enableOperacao($this->b, 'pinhabel');
    $this->owner = $this->member($this->a, 'tenant_owner');
    $this->in = fn ($tenant, Closure $fn) => $this->context()->run($tenant, $fn);
    $this->trocar = function ($tenant, User $user): void {
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->login($tenant, $user);
    };
    $this->api = fn (string $acao, array $dados = [], $tenant = null) => $this->postJson($this->url($tenant ?? $this->a, '/operacao/pinhabel/api'), ['acao' => $acao, 'dados' => $dados]);
    $this->agendar = fn (array $extra = [], $tenant = null) => ($this->api)('agendarCirurgia', $extra + [
        'paciente' => 'Ana Exemplo', 'data' => '2026-12-20', 'horario' => '07:00', 'hospital' => 'Hospital Exemplo',
        'procedimento' => 'Procedimento Exemplo', 'descricao' => 'Levar exames', 'observacoes' => 'Jejum',
        'emails_calendario' => ['Agenda@Clinica.example', 'sem-arroba'],
    ], $tenant);
    // Corpo enviado ao script: JSON em text/plain, como a ponte do legado.
    $this->corpo = fn (Pedido $p): array => (array) json_decode($p->body(), true);

    $this->login($this->a, $this->owner);
    ($this->api)('catalogoAdicionarItem', ['tipo' => 'hospitais', 'item' => 'Hospital Exemplo', 'endereco' => 'Rua Exemplo, 100'])->assertOk();
});

afterEach(fn () => Carbon::setTestNow());

it('sem script configurado nada sai do sistema e a tela recebe o aviso', function () {
    Http::fake();
    ($this->agendar)()->assertOk()->assertJson(['calendar' => ['ok' => false, 'motivo' => 'Google Agenda ainda não ligado no sistema']]);
    ($this->agendar)(['emails_calendario' => []])->assertOk()->assertJsonMissingPath('calendar');
    Http::assertNothingSent();
    expect(($this->in)($this->a, fn () => GoogleFila::query()->count()))->toBe(0);
});

it('agendar cria o evento no formato do legado e grava o código do evento', function () {
    GoogleAgenda::salvar($this->a, PIN_SCRIPT_A, str_repeat('k', 32));
    Http::fake([PIN_SCRIPT_A => Http::response(['ok' => true, 'eventId' => 'ev-1'])]);

    $cg = ($this->agendar)()->assertOk()->assertJson(['calendar' => ['ok' => true, 'eventId' => 'ev-1']])->json('id_agendamento');
    Http::assertSent(fn (Pedido $p) => $p->url() === PIN_SCRIPT_A && str_starts_with($p->header('Content-Type')[0], 'text/plain')
        && ($this->corpo)($p) === [
            'token' => str_repeat('k', 32), 'paciente' => 'Ana Exemplo', 'procedimento' => 'Procedimento Exemplo', 'hospital' => 'Hospital Exemplo',
            'endereco' => 'Rua Exemplo, 100', 'data' => '2026-12-20', 'horario' => '07:00', 'descricao' => 'Levar exames', 'observacoes' => 'Jejum',
            'emails' => ['agenda@clinica.example'],
        ]);
    expect(($this->in)($this->a, fn () => AgendaCirurgica::query()->where('codigo', $cg)->sole()->calendar_event_id))->toBe('ev-1')
        ->and(($this->in)($this->a, fn () => GoogleFila::query()->count()))->toBe(0);
});

it('editar move o evento; sem evento, cria com os e-mails ativos; cancelar exclui', function () {
    GoogleAgenda::salvar($this->a, PIN_SCRIPT_A, str_repeat('k', 32));
    ($this->api)('salvarEmailAgenda', ['email' => 'time@clinica.example'])->assertOk();
    ($this->api)('salvarEmailAgenda', ['email' => 'inativo@clinica.example', 'ativo' => false])->assertOk();
    $c = ($this->api)('fecharCirurgia', ['paciente' => 'Ana Exemplo', 'consultora' => 'Consultora Exemplo', 'valor' => 10000, 'data_fechamento' => '2026-12-01'])->json('id_cirurgia');
    Http::fake([PIN_SCRIPT_A => Http::sequence()
        ->push(['ok' => true, 'eventId' => 'ev-novo'])
        ->push(['ok' => true, 'eventId' => 'ev-novo'])
        ->push(['ok' => true])]);

    // Agendado sem e-mails: não tem evento. A edição cria com os e-mails ativos.
    $cg = ($this->agendar)(['emails_calendario' => []])->json('id_agendamento');
    ($this->api)('atualizarCirurgia', ['id_cirurgia' => $c, 'id_agendamento' => $cg, 'data_cirurgia' => '2026-12-22'])
        ->assertOk()->assertJson(['calendar' => ['ok' => true, 'eventId' => 'ev-novo', 'criado' => true]]);
    Http::assertSent(fn (Pedido $p) => (($this->corpo)($p)['emails'] ?? null) === ['time@clinica.example'] && ($this->corpo)($p)['data'] === '2026-12-22');

    // Com evento: move, com título, local e descrição do legado.
    ($this->api)('atualizarCirurgia', ['id_cirurgia' => $c, 'id_agendamento' => $cg, 'horario' => '09:30'])->assertOk()->assertJson(['calendar' => ['ok' => true]]);
    Http::assertSent(fn (Pedido $p) => ($this->corpo)($p) === [
        'token' => str_repeat('k', 32), 'op' => 'mover', 'eventId' => 'ev-novo', 'data' => '2026-12-22', 'horario' => '09:30',
        'titulo' => 'Ana Exemplo | Procedimento Exemplo', 'location' => 'Rua Exemplo, 100',
        'descricao' => "Hospital: Hospital Exemplo\n\nLevar exames\n\nObservações: Jejum",
    ]);

    // Cancelar exclui o evento.
    ($this->api)('cancelarCirurgia', ['id_cirurgia' => $c, 'id_agendamento' => $cg])->assertOk()->assertJson(['calendar' => ['ok' => true]]);
    Http::assertSent(fn (Pedido $p) => ($this->corpo)($p) === ['token' => str_repeat('k', 32), 'op' => 'excluir', 'eventId' => 'ev-novo']);
    Http::assertSentCount(3);
});

it('cancelar pela agenda da consultora, sem fechamento, também exclui o evento', function () {
    GoogleAgenda::salvar($this->a, PIN_SCRIPT_A, str_repeat('k', 32));
    Http::fake([PIN_SCRIPT_A => Http::sequence()->push(['ok' => true, 'eventId' => 'ev-2'])->push(['ok' => false, 'motivo' => 'evento nao encontrado'])]);
    $cg = ($this->agendar)()->json('id_agendamento');

    ($this->api)('cancelarPelaAgenda', ['id_agendamento' => $cg])->assertOk()->assertJson(['sincronizado' => 'agenda', 'calendar' => ['motivo' => 'evento nao encontrado']]);
    Http::assertSent(fn (Pedido $p) => (($this->corpo)($p)['op'] ?? null) === 'excluir' && ($this->corpo)($p)['eventId'] === 'ev-2');
    expect(($this->in)($this->a, fn () => GoogleFila::query()->count()))->toBe(0);
});

it('Google fora do ar: a cirurgia fica gravada, o envio fica na fila e o reenvio resolve', function () {
    GoogleAgenda::salvar($this->a, PIN_SCRIPT_A, str_repeat('k', 32));
    Http::fake([PIN_SCRIPT_A => Http::sequence()->push(['ok' => false, 'motivo' => 'nenhuma agenda acessivel'])->push(['ok' => true, 'eventId' => 'ev-9'])]);

    $cg = ($this->agendar)()->assertOk()
        ->assertJson(['calendar' => ['ok' => false, 'motivo' => 'Google recusou: nenhuma agenda acessivel (nova tentativa automática em até 5 minutos)']])
        ->json('id_agendamento');
    $fila = ($this->in)($this->a, fn () => GoogleFila::query()->sole());
    expect([$fila->op, $fila->tentativas, $fila->ultimo_erro])->toBe(['criar', 1, 'Google recusou: nenhuma agenda acessivel']);

    Artisan::call('operacao-pinhabel:google-reenviar');
    expect(Artisan::output())->toContain('1 enviado(s), 0 ainda pendente(s)')
        ->and(($this->in)($this->a, fn () => [GoogleFila::query()->count(), AgendaCirurgica::query()->where('codigo', $cg)->sole()->calendar_event_id]))->toBe([0, 'ev-9']);
});

it('cancelar antes do reenvio descarta o envio pendente', function () {
    GoogleAgenda::salvar($this->a, PIN_SCRIPT_A, str_repeat('k', 32));
    Http::fake([PIN_SCRIPT_A => Http::response(['ok' => false, 'motivo' => 'fora do ar'])]);
    $cg = ($this->agendar)()->json('id_agendamento');

    ($this->api)('cancelarPelaAgenda', ['id_agendamento' => $cg])->assertJson(['calendar' => ['ok' => false, 'motivo' => 'sem eventId']]);
    expect(($this->in)($this->a, fn () => GoogleFila::query()->count()))->toBe(0);
    Http::assertSentCount(1);
});

it('cada clínica usa o próprio script e a própria chave', function () {
    GoogleAgenda::salvar($this->a, PIN_SCRIPT_A, str_repeat('a', 32));
    GoogleAgenda::salvar($this->b, PIN_SCRIPT_B, str_repeat('b', 32));
    Http::fake(['*' => Http::response(['ok' => true, 'eventId' => 'ev'])]);

    ($this->agendar)()->assertOk();
    ($this->trocar)($this->b, $this->member($this->b, 'tenant_owner'));
    ($this->agendar)(['emails_calendario' => ['beta@clinica.example']], $this->b)->assertOk();

    Http::assertSent(fn (Pedido $p) => $p->url() === PIN_SCRIPT_A && ($this->corpo)($p)['token'] === str_repeat('a', 32) && ($this->corpo)($p)['endereco'] === 'Rua Exemplo, 100');
    Http::assertSent(fn (Pedido $p) => $p->url() === PIN_SCRIPT_B && ($this->corpo)($p)['token'] === str_repeat('b', 32) && ($this->corpo)($p)['endereco'] === '');
});

it('plataforma: grava o endereço e a chave criptografada, só do script do Google, e nunca mostra a chave', function () {
    $admin = User::factory()->create();
    PlatformAdmin::query()->create(['user_id' => $admin->id, 'status' => 'active']);
    $rota = fn () => 'http://admin.localhost/clientes/'.$this->a->public_id.'/operacao_pinhabel/google';

    // O dono da clínica não entra na plataforma.
    $this->get($rota())->assertRedirect();

    $this->app['auth']->forgetGuards();
    $this->flushSession();
    $this->post('http://admin.localhost/login', ['login' => $admin->email, 'password' => 'senha-de-teste-123']);

    $this->put($rota(), ['url' => 'https://exemplo.com/exec', 'token' => str_repeat('x', 32)])->assertSessionHasErrors('url');
    $this->put($rota(), ['url' => PIN_SCRIPT_A])->assertSessionHasErrors('token');
    $this->put($rota(), ['url' => PIN_SCRIPT_A, 'token' => str_repeat('s', 32)])->assertSessionHasNoErrors();

    $this->a->refresh();
    expect(json_encode($this->a->settings))->not->toContain(str_repeat('s', 32))
        ->and(GoogleAgenda::config($this->a))->toBe(['url' => PIN_SCRIPT_A, 'token' => str_repeat('s', 32)]);
    $this->get($rota())->assertOk()->assertSee(PIN_SCRIPT_A)->assertDontSee(str_repeat('s', 32))->assertSee('deixe em branco para manter');

    // Trocar só o endereço mantém a chave; desligar apaga.
    $this->put($rota(), ['url' => PIN_SCRIPT_B, 'token' => ''])->assertSessionHasNoErrors();
    expect(GoogleAgenda::config($this->a->refresh()))->toBe(['url' => PIN_SCRIPT_B, 'token' => str_repeat('s', 32)]);
    $this->put($rota(), ['remover' => '1']);
    expect(GoogleAgenda::config($this->a->refresh()))->toBeNull();

    // Cliente sem o módulo: 404.
    $this->get('http://admin.localhost/clientes/'.$this->tenant('gama')->public_id.'/operacao_pinhabel/google')->assertNotFound();
});
