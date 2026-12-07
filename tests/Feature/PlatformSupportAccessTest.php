<?php

use App\Core\Audit\Models\AuditLog;
use App\Core\Employees\EmployeeService;
use App\Core\Platform\Models\PlatformAdmin;
use App\Core\Tenancy\Models\Tenant;
use App\Core\Users\Models\Membership;
use App\Core\Users\Models\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

// ADR 0017: acesso de suporte da MedSales em cada cliente.

beforeEach(function () {
    Notification::fake();
    $this->syncAccess();
    $this->admin = User::factory()->create(['name' => 'Suporte Teste']);
    PlatformAdmin::query()->create(['user_id' => $this->admin->id, 'status' => 'active']);
    $this->platform = fn () => $this->post('http://admin.localhost/login', ['login' => $this->admin->email, 'password' => 'senha-de-teste-123']);
    $this->enterClinic = fn (Tenant $tenant) => $this->post($this->url($tenant, '/login'), ['login' => $this->admin->email, 'password' => 'senha-de-teste-123']);
    $this->support = fn (Tenant $tenant) => $this->context()->run($tenant, fn () => Membership::query()->where('user_id', $this->admin->id)->with('roles')->first());
    $this->create = function (): Tenant {
        ($this->platform)();
        $this->post('http://admin.localhost/clientes', ['name' => 'Clínica Nova', 'subdomain' => 'nova', 'owner_email' => 'dona@example.com'])->assertSessionHasNoErrors();
        $this->post('http://admin.localhost/logout');

        return Tenant::query()->where('subdomain', 'nova')->sole();
    };
});

it('cadastrar cliente dá ao admin da plataforma o acesso de Super Adm marcado como suporte', function () {
    $outro = $this->tenant('alfa');
    $nova = ($this->create)();

    $vinculo = ($this->support)($nova);
    expect($vinculo->support)->toBeTrue()->and($vinculo->status)->toBe('active')
        ->and($vinculo->roles->pluck('slug')->all())->toBe(['tenant_owner'])
        ->and(($this->support)($outro))->toBeNull();
    expect(AuditLog::query()->where('action', 'platform.tenant.support_granted')->count())->toBe(1);

    ($this->enterClinic)($nova)->assertRedirect();
    $this->assertAuthenticatedAs($this->admin);
    $this->get($this->url($nova, '/equipe'))->assertOk()->assertSee('Suporte MedSales')->assertSee('Só a MedSales altera ou remove.');
});

it('a clínica vê o acesso de suporte, mas não altera, suspende, troca senha nem exclui', function () {
    $nova = ($this->create)();
    $dona = $this->member($nova, 'tenant_owner');
    $vinculo = ($this->support)($nova);
    $this->login($nova, $dona);

    $rota = $this->url($nova, "/equipe/{$vinculo->public_id}");
    $this->get($this->url($nova, '/equipe'))->assertOk()->assertDontSee('href="'.$rota.'"', false);
    $this->get($rota)->assertForbidden();
    $this->put($rota.'/status', ['status' => 'suspended'])->assertForbidden();
    $this->put($rota.'/senha', ['password' => 'outra-senha-123', 'password_confirmation' => 'outra-senha-123'])->assertForbidden();
    $this->delete($rota)->assertForbidden();
    expect(($this->support)($nova)->status)->toBe('active');
});

it('o acesso de suporte não conta como Super Adm da clínica', function () {
    $nova = ($this->create)();
    $usuaria = $this->member($nova, 'tenant_owner');
    $dona = $this->context()->run($nova, fn () => Membership::query()->where('user_id', $usuaria->id)->with(['roles', 'user'])->sole());

    // Mesmo o suporte, que é Super Adm, não deixa a clínica sem um Super Adm próprio.
    $this->context()->run($nova, fn () => app(EmployeeService::class)->setStatus($dona, 'suspended', $this->admin));
})->throws(ValidationException::class, 'O cliente precisa ter ao menos um Super Adm ativo.');

it('a plataforma remove o acesso de suporte e ele deixa de entrar', function () {
    $nova = ($this->create)();
    $vinculo = ($this->support)($nova);

    ($this->platform)();
    $this->get("http://admin.localhost/clientes/{$nova->public_id}")->assertOk()->assertSee('Suporte MedSales')->assertSee('Remover acesso de suporte');
    $this->delete("http://admin.localhost/clientes/{$nova->public_id}/suporte/{$vinculo->public_id}")->assertRedirect()->assertSessionHas('status', 'Acesso de suporte removido deste cliente.');
    $this->post('http://admin.localhost/logout');

    $removido = ($this->support)($nova);
    expect($removido->status)->toBe('removed')->and($removido->roles)->toBeEmpty();
    expect(AuditLog::query()->where('action', 'platform.tenant.support_revoked')->count())->toBe(1);

    ($this->enterClinic)($nova)->assertSessionHasErrors('login');
    $this->assertGuest();
});

it('a plataforma não remove pelo mesmo caminho um vínculo que não é de suporte', function () {
    $nova = ($this->create)();
    $dona = $this->member($nova, 'tenant_owner');
    $id = $this->context()->run($nova, fn () => Membership::query()->where('user_id', $dona->id)->sole()->public_id);

    ($this->platform)();
    $this->delete("http://admin.localhost/clientes/{$nova->public_id}/suporte/{$id}")->assertNotFound();
});

it('o comando aplica aos clientes já cadastrados sem duplicar nem refazer o que foi removido', function () {
    $alfa = $this->tenant('alfa');
    $beta = $this->tenant('beta');
    $colega = $this->member($beta, 'tenant_owner', $this->admin);

    $this->artisan('platform:acesso-suporte')->assertSuccessful();
    $this->artisan('platform:acesso-suporte')->assertSuccessful();

    expect(($this->support)($alfa)->support)->toBeTrue()
        ->and($this->context()->run($alfa, fn () => Membership::query()->where('user_id', $this->admin->id)->count()))->toBe(1)
        // Quem já é da equipe do cliente continua como está.
        ->and(($this->support)($beta)->support)->toBeFalse()
        ->and($colega->is($this->admin))->toBeTrue();

    $vinculo = ($this->support)($alfa);
    ($this->platform)();
    $this->delete("http://admin.localhost/clientes/{$alfa->public_id}/suporte/{$vinculo->public_id}")->assertRedirect();
    $this->artisan('platform:acesso-suporte', ['--cliente' => 'alfa'])->assertSuccessful();
    expect(($this->support)($alfa)->status)->toBe('removed');
});

it('admin inativo da plataforma não ganha acesso', function () {
    PlatformAdmin::query()->update(['status' => 'revoked']);
    $alfa = $this->tenant('alfa');

    $this->artisan('platform:acesso-suporte')->assertSuccessful();
    expect(($this->support)($alfa))->toBeNull();
});
