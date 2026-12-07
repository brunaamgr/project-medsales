<?php

use App\Core\Features\Models\Feature;
use App\Core\Features\Models\TenantFeature;
use App\Core\Modules\Entitlements;
use App\Core\Modules\Exceptions\InvalidModuleManifest;
use App\Core\Modules\ModuleManifest;
use App\Core\Platform\Models\PlatformAdmin;
use App\Core\Platform\SyncEntitlements;
use App\Core\Users\Models\User;

// OP04: funcionalidade que depende de outra e cards do Início só valem quando a plataforma libera.
// A dependência usa o módulo de teste Extra ("relatorio" requer "dois").

const ADMIN_HOST = 'http://admin.localhost';

beforeEach(function () {
    $this->syncAccess();
    [$this->a, $this->b] = [$this->tenant('alfa'), $this->tenant('beta')];
    foreach ([$this->a, $this->b] as $tenant) {
        $this->enableOperacao($tenant, 'mychelle');
    }
    $this->owner = $this->member($this->a, 'tenant_owner');
    $this->in = fn ($tenant, Closure $fn) => $this->context()->run($tenant, $fn);
    $this->has = fn ($tenant, string $feature): bool => ($this->in)($tenant, function () use ($feature): bool {
        app(Entitlements::class)->flush();

        return app(Entitlements::class)->feature($feature);
    });
    $this->admin = function (): void {
        $admin = User::factory()->create();
        PlatformAdmin::query()->create(['user_id' => $admin->id, 'status' => 'active']);
        $this->post(ADMIN_HOST.'/login', ['login' => $admin->email, 'password' => 'senha-de-teste-123']);
    };
});

it('manifesto recusa requires para funcionalidade inexistente ou para si mesma', function (array $features) {
    ModuleManifest::fromArray(['slug' => 'extra', 'name' => 'Extra', 'features' => $features], '/tmp');
})->throws(InvalidModuleManifest::class)->with([
    'inexistente' => [['a' => ['name' => 'A', 'requires' => 'b']]],
    'si mesma' => [['a' => ['name' => 'A', 'requires' => 'a']]],
]);

it('tira do pedido a funcionalidade sem base, em cadeia, sem tocar outros módulos', function () {
    $m = ModuleManifest::fromArray(['slug' => 'extra', 'name' => 'Extra', 'features' => [
        'a' => ['name' => 'A'], 'b' => ['name' => 'B', 'requires' => 'a'], 'c' => ['name' => 'C', 'requires' => 'b'],
    ]], '/tmp');

    expect($m->withRequirements(['extra.b', 'extra.c', 'outro.x']))->toBe(['outro.x'])
        ->and($m->withRequirements(['extra.a', 'extra.c']))->toBe(['extra.a'])
        ->and($m->withRequirements(['extra.c', 'extra.a', 'extra.b']))->toBe(['extra.c', 'extra.a', 'extra.b']);
});

it('funcionalidade não liga sem a base, e desligar a base desliga a dependente', function () {
    $this->withFixtureModules();
    ($this->admin)();
    $modulos = ['operacao', 'extra'];
    $this->put(ADMIN_HOST."/clientes/{$this->a->public_id}/modulos", ['modules' => $modulos, 'features' => ['operacao.painel', 'extra.relatorio']])->assertSessionHasNoErrors();
    expect(($this->has)($this->a, 'extra.relatorio'))->toBeFalse();

    $this->put(ADMIN_HOST."/clientes/{$this->a->public_id}/modulos", ['modules' => $modulos, 'features' => ['operacao.painel', 'extra.dois', 'extra.relatorio']])->assertSessionHasNoErrors();
    expect(($this->has)($this->a, 'extra.relatorio'))->toBeTrue()
        ->and(($this->has)($this->b, 'extra.relatorio'))->toBeFalse();

    $this->put(ADMIN_HOST."/clientes/{$this->a->public_id}/modulos", ['modules' => $modulos, 'features' => ['operacao.painel', 'extra.relatorio']])->assertSessionHasNoErrors();
    expect(($this->has)($this->a, 'extra.relatorio'))->toBeFalse()
        // A Operação não é tocada.
        ->and(($this->in)($this->a, fn () => app(SyncEntitlements::class)->snapshot()['features']))->toContain('operacao.painel')->not->toContain('extra.relatorio');
});

it('liberação pelo catálogo do módulo também respeita a dependência', function () {
    $this->withFixtureModules();
    ($this->admin)();
    $input = ['tenants' => [$this->a->public_id => ['module' => 1, 'features' => ['extra.relatorio', 'extra.um']]]];
    $this->post(ADMIN_HOST.'/modulos/extra/liberacao', $input)->assertOk()->assertDontSee('Relatório extra');
});

it('mesmo com a linha ligada no banco, sem a base a funcionalidade vale como desligada', function () {
    $this->withFixtureModules();
    $this->enable($this->a, 'extra', ['um']);
    ($this->in)($this->a, fn () => TenantFeature::query()->create(['feature_id' => Feature::query()->where('slug', 'extra.relatorio')->sole()->id, 'enabled' => true]));

    expect(($this->has)($this->a, 'extra.relatorio'))->toBeFalse();
    $this->enableFeatures($this->a, 'extra.dois');
    expect(($this->has)($this->a, 'extra.relatorio'))->toBeTrue();
});

it('o núcleo aparece na liberação do cliente e os cards podem ser ligados', function () {
    $this->withFixtureModules();
    ($this->admin)();
    $this->get(ADMIN_HOST."/clientes/{$this->a->public_id}")->assertOk()
        ->assertSee('(sempre ativo)')->assertSee('Cards de atalho no Início')->assertSee('Requer Dois')
        ->assertDontSee('name="modules[]" value="core"', false);

    $this->put(ADMIN_HOST."/clientes/{$this->a->public_id}/modulos", ['modules' => ['operacao'], 'features' => ['operacao.painel', 'core.inicio_atalhos']])->assertSessionHasNoErrors();
    expect(($this->has)($this->a, 'core.inicio_atalhos'))->toBeTrue()->and(($this->has)($this->b, 'core.inicio_atalhos'))->toBeFalse();

    // Liberar outro módulo pelo catálogo não derruba a funcionalidade do núcleo.
    $this->put(ADMIN_HOST.'/modulos/extra/liberacao', ['tenants' => [$this->a->public_id => ['module' => 1, 'features' => ['extra.um']]], 'seen' => [$this->a->public_id => hash('sha256', json_encode(['module' => false, 'features' => []]))]])
        ->assertSessionHasNoErrors();
    expect(($this->has)($this->a, 'extra.um'))->toBeTrue()->and(($this->has)($this->a, 'core.inicio_atalhos'))->toBeTrue();
});

it('Início sem os cards mostra só a saudação; os cards ligam separado', function () {
    $this->login($this->a, $this->owner);
    $this->get($this->url($this->a, '/'))->assertOk()->assertSee('Use o menu para acessar')->assertDontSee('Áreas do sistema');

    $this->enableFeatures($this->a, 'core.inicio_atalhos');
    $this->get($this->url($this->a, '/'))->assertSee('Áreas do sistema')->assertSee('Gestão Operacional')->assertDontSee('Use o menu para acessar');
});
