<?php

use App\Core\Platform\SyncEntitlements;
use App\Core\Tenancy\Models\Tenant;
use App\Core\Users\Models\User;
use Database\Seeders\DemoSeeder;

it('monta Pinhabel e Mychelle com a Operação copiada', function () {
    $this->seed(DemoSeeder::class);
    [$p, $m] = [Tenant::query()->where('slug', 'pinhabel')->sole(), Tenant::query()->where('slug', 'mychelleamaral')->sole()];

    expect($this->context()->run($p, fn () => app(SyncEntitlements::class)->snapshot()))->toMatchArray(['modules' => ['bonificacoes', 'operacao', 'painelcomercial', 'painelcontrole', 'precificacao', 'processos', 'scripts']])
        ->and($this->context()->run($p, fn () => app(SyncEntitlements::class)->snapshot()['features']))->toContain('operacao.pinhabel_painel', 'operacao.pinhabel_entradas', 'core.inicio_atalhos')->not->toContain('operacao.painel')
        ->and($this->context()->run($m, fn () => app(SyncEntitlements::class)->snapshot()['features']))->toContain('operacao.painel', 'core.inicio_atalhos');
});

it('rodar de novo não duplica nem desfaz ajustes', function () {
    $this->seed(DemoSeeder::class);
    $tenant = Tenant::query()->where('slug', 'pinhabel')->sole();
    app(SyncEntitlements::class)->handle($tenant, [], []);
    $this->seed(DemoSeeder::class);

    $this->context()->run($tenant, fn () => expect(app(SyncEntitlements::class)->snapshot()['modules'])->toBe([]));
    expect(Tenant::query()->count())->toBe(2);
});

it('renomeia o cliente da demonstração anterior e mantém as pessoas', function () {
    $this->syncAccess();
    $old = $this->tenant('alfa');
    $user = $this->member($old, 'tenant_owner', User::factory()->create(['email' => 'owner@alfa.example']));
    $this->seed(DemoSeeder::class);

    expect($old->refresh()->subdomain)->toBe('pinhabel')
        ->and($user->refresh()->email)->toBe('owner@pinhabel.example')
        ->and(Tenant::query()->whereIn('slug', ['alfa', 'beta'])->exists())->toBeFalse();
});

it('usa só e-mails sintéticos', function () {
    $this->seed(DemoSeeder::class);

    expect(User::query()->where('email', 'not like', '%.example')->count())->toBe(0);
});
