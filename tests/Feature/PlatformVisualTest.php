<?php

use App\Core\Invitations\InvitationService;
use App\Core\Modules\ModuleRegistry;
use App\Core\Platform\Models\PlatformAdmin;
use App\Core\Roles\Models\Role;
use App\Core\Tenancy\Models\Tenant;
use App\Core\Users\Models\User;
use Illuminate\Support\Facades\Notification;

// PL02: novo visual do painel da plataforma. Só leitura do que já existia; nada de dado de um cliente aparece em outro.

beforeEach(function () {
    Notification::fake();
    $this->syncAccess();
    $this->admin = User::factory()->create();
    PlatformAdmin::query()->create(['user_id' => $this->admin->id, 'status' => 'active']);
    $this->post('http://admin.localhost/login', ['login' => $this->admin->email, 'password' => 'senha-de-teste-123']);
    $this->issue = fn (Tenant $tenant, string $email) => $this->context()->run($tenant, fn () => app(InvitationService::class)->issue($email, Role::system('tenant_owner'), $this->admin));
});

it('filtra clientes por situação', function () {
    $this->tenant('alfa');
    $this->tenant('beta')->update(['status' => 'suspended']);

    $this->get('http://admin.localhost/clientes')->assertOk()->assertSee('alfa.localhost')->assertSee('beta.localhost')
        ->assertSeeInOrder(['Todos', '2', 'Ativos', '1', 'Suspensos', '1']);
    $this->get('http://admin.localhost/clientes?situacao=suspensos')->assertOk()->assertSee('beta.localhost')->assertDontSee('alfa.localhost');
    $this->get('http://admin.localhost/clientes?situacao=ativos')->assertOk()->assertSee('alfa.localhost')->assertDontSee('beta.localhost');
    // Valor desconhecido mostra todos.
    $this->get('http://admin.localhost/clientes?situacao=xyz')->assertOk()->assertSee('alfa.localhost')->assertSee('beta.localhost');
});

it('lista quantos módulos cada cliente tem e soma convites e pessoas no foco de hoje', function () {
    [$a, $b] = [$this->tenant('alfa'), $this->tenant('beta')];
    $this->enable($a, 'operacao', ['painel']);
    $this->member($a);
    $this->member($b);
    ($this->issue)($b, 'convite@example.com');
    $total = count(app(ModuleRegistry::class)->business());

    $this->get('http://admin.localhost/clientes')->assertOk()->assertSeeInOrder(['Alfa', '1</b> de '.$total, 'Beta', '0</b> de '.$total], false)->assertSee('1 convite');
    $this->get('http://admin.localhost/')->assertOk()->assertSee('Foco de hoje')
        ->assertSeeInOrder(['1', 'convite esperando a pessoa aceitar'])
        ->assertSeeInOrder(['Pessoas com acesso', '2']);
});

it('ficha do cliente abre na aba certa e mostra a prévia do que o cliente vê', function () {
    $a = $this->tenant('alfa');
    $ficha = "http://admin.localhost/clientes/{$a->public_id}";

    $this->get($ficha)->assertOk()->assertSee('Como o cliente vê')->assertSee('id="aba-modulos" aria-controls="modulos" data-aba="modulos" x-on:click="ir" aria-selected="true"', false)
        ->assertSee('data-painel="pessoas"  hidden', false);

    $this->post("{$ficha}/convites", ['email' => 'nova@example.com'])->assertRedirect();
    $this->get($ficha)->assertSee('data-aba="convites" x-on:click="ir" aria-selected="true"', false);

    // Erro no convite: volta com a aba Convites aberta para mostrar o erro.
    $this->from($ficha)->followingRedirects()->post("{$ficha}/convites", ['email' => 'invalido'])
        ->assertSee('id="email-erro"', false)->assertSee('data-aba="convites" x-on:click="ir" aria-selected="true"', false);
});
