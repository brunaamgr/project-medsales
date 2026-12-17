<?php

use App\Core\Audit\Models\AuditLog;
use App\Core\Modules\ModuleRegistry;
use App\Core\Platform\Models\PlatformAdmin;
use App\Core\Platform\ModuleRelease;
use App\Core\Platform\SyncEntitlements;
use App\Core\Users\Models\User;

const CATALOGO = 'http://admin.localhost/modulos';

// A Operação copiada tem uma só funcionalidade (essencial); a liberação por funcionalidade usa o módulo de teste Extra.

beforeEach(function () {
    $this->syncAccess();
    [$this->a, $this->b] = [$this->tenant('alfa'), $this->tenant('beta')];
    $this->withFixtureModules();
    $this->enable($this->a, 'operacao', ['painel']);
    $this->enable($this->a, 'extra', ['um', 'dois']);
    $this->in = fn ($tenant, Closure $fn) => $this->context()->run($tenant, $fn);
    $this->state = fn ($tenant) => ($this->in)($tenant, fn () => app(SyncEntitlements::class)->snapshot());
    $this->real = fn () => new ModuleRegistry([app_path('Core/module.php'), ...(glob(app_path('Modules/*/module.php')) ?: [])]);
    $this->admin = function () {
        $admin = User::factory()->create();
        PlatformAdmin::query()->create(['user_id' => $admin->id, 'status' => 'active']);
        $this->post('http://admin.localhost/login', ['login' => $admin->email, 'password' => 'senha-de-teste-123']);
    };
    $this->row = fn (bool $module, array $features = [], string $slug = 'extra') => ['module' => $module ? 1 : 0, 'features' => array_map(fn ($f) => "{$slug}.{$f}", $features)];
    $this->review = fn (array $tenants, string $module = 'extra') => $this->post(CATALOGO."/{$module}/liberacao", ['tenants' => $tenants]);
    // Confere e confirma como a pessoa faria: usa a impressão que a tela de conferência mostrou.
    $this->release = function (array $tenants, string $module = 'extra') {
        $page = ($this->review)($tenants, $module)->assertOk()->getContent();
        preg_match_all('/name="seen\[([^\]]+)\]" value="([^"]+)"/', $page, $m);
        $seen = array_combine($m[1], $m[2]);

        return $this->put(CATALOGO."/{$module}/liberacao", ['tenants' => array_intersect_key($tenants, $seen), 'seen' => $seen]);
    };
});

it('é só da plataforma', function () {
    $this->get(CATALOGO)->assertRedirect('http://admin.localhost/login');
    $this->flushSession();
    $this->login($this->a, $this->member($this->a, 'tenant_owner'));
    foreach (['/modulos', '/modulos/operacao'] as $path) {
        $this->get($this->url($this->a, $path))->assertNotFound();
    }
    $this->post($this->url($this->a, '/modulos/operacao/liberacao'), [])->assertNotFound();
    $this->put($this->url($this->a, '/modulos/operacao/liberacao'), [])->assertNotFound();
});

it('administrador revogado perde o acesso no clique seguinte', function () {
    ($this->admin)();
    $this->get(CATALOGO)->assertOk();
    PlatformAdmin::query()->update(['status' => 'revoked']);
    ($this->review)([$this->b->public_id => ($this->row)(true)])->assertRedirect('http://admin.localhost/login');
});

it('lista os módulos com situação e uso', function () {
    ($this->admin)();
    $this->get('http://admin.localhost/')->assertSee('Módulos');
    $this->get(CATALOGO)->assertOk()->assertSee('Operação')->assertSee('30 de 30 funcionalidades prontas')->assertSee('5 de 5 funcionalidades prontas')->assertSee('Pré-anamnese')->assertSee('1 cliente ·')
        // PL02: o cartão lista as funcionalidades ("Pacientes" é uma delas); o que não pode aparecer é o módulo.
        ->assertDontSee('Núcleo')->assertDontSee('/modulos/pacientes', false)->assertDontSee('/modulos/core', false)->assertSee('Acompanhamento')
        ->assertSee('Extra')->assertSee('3 de 4 funcionalidades prontas')->assertSee('Previsto')->assertSee('0 de 2');
});

it('o catálogo real tem a Operação (linhas Mychelle e Pinhabel) e o Acompanhamento e a Pré-anamnese (ADR 0018 a 0020) e os módulos vindos dos sistemas externos (ADR 0021)', function () {
    expect(array_keys(($this->real)()->business()))->toBe(['acompanhamento', 'bonificacoes', 'operacao', 'painelcomercial', 'painelcontrole', 'preanamnese', 'precificacao', 'processos', 'scripts']);
});

it('mostra funcionalidades, permissões, situação, configurações e clientes', function () {
    ($this->admin)();
    $this->get(CATALOGO.'/operacao')->assertOk()
        ->assertSeeInOrder(['Painel da Operação', 'pronta', 'essencial'])->assertSee('Painel: Agendamentos')->assertSee('Painel: Configurações (engrenagem)')
        ->assertSee('Alfa')->assertSee('Beta')->assertDontSee('em breve');
    $this->get(CATALOGO.'/extra')->assertOk()->assertSeeInOrder(['Um', 'pronta', 'Relatório extra', 'Requer Dois', 'Breve', 'em breve']);
    $this->get(CATALOGO.'/previsto')->assertOk()->assertSee('ainda sem telas');
    foreach (['core', 'xpto', 'pacientes'] as $slug) {
        $this->get(CATALOGO."/{$slug}")->assertNotFound();
        ($this->review)([], $slug)->assertNotFound();
    }
});

it('não mostra dado de cliente', function () {
    $this->enableFeatures($this->a, 'operacao.agendamentos');
    $owner = $this->member($this->a, 'tenant_owner');
    $this->login($this->a, $owner);
    $this->postJson($this->url($this->a, '/operacao/api'), ['acao' => 'cadastrarPaciente', 'dados' => ['nome' => 'Paciente Sintético']])->assertOk();
    $this->post($this->url($this->a, '/logout'));
    ($this->admin)();
    $this->get(CATALOGO.'/operacao')->assertDontSee('Paciente Sintético')->assertDontSee($owner->email);
});

it('a conferência mostra o que muda e não grava', function () {
    ($this->admin)();
    $before = [($this->state)($this->a), ($this->state)($this->b)];
    ($this->review)([
        $this->a->public_id => ($this->row)(true, ['um']),
        $this->b->public_id => ($this->row)(true, ['um']),
    ])->assertOk()->assertSeeInOrder(['Alfa', 'Dois', 'Beta', 'Módulo Extra, Um', 'Confirmar liberação']);
    expect([($this->state)($this->a), ($this->state)($this->b)])->toBe($before);
});

it('libera e desliga só nos clientes marcados, valendo na hora', function () {
    ($this->admin)();
    $a = ($this->state)($this->a);
    ($this->release)([$this->a->public_id => ($this->row)(true, ['um', 'dois']), $this->b->public_id => ($this->row)(true, ['um'])])
        ->assertRedirect(CATALOGO.'/extra')->assertSessionHas('status', 'Liberação atualizada em 1 cliente.');
    expect(($this->state)($this->a))->toBe($a)->and(($this->state)($this->b))->toBe(['modules' => ['extra'], 'features' => ['extra.um']]);

    ($this->release)([$this->b->public_id => ($this->row)(false)])->assertSessionHasNoErrors();
    expect(($this->state)($this->b))->toBe(['modules' => [], 'features' => []]);
});

it('marcar só o módulo liga as funcionalidades padrão', function () {
    ($this->admin)();
    ($this->release)([$this->b->public_id => ($this->row)(true)]);
    ($this->release)([$this->b->public_id => ($this->row)(true, [], 'operacao')], 'operacao');
    expect(($this->state)($this->b)['features'])->toBe(['extra.um']);
});

it('com o módulo já ligado, tirar todas as funcionalidades é respeitado', function () {
    ($this->admin)();
    ($this->release)([$this->a->public_id => ($this->row)(true)]);
    expect(($this->state)($this->a))->toBe(['modules' => ['extra', 'operacao'], 'features' => ['operacao.painel']]);
});

it('não muda os outros módulos do cliente', function () {
    ($this->admin)();
    ($this->release)([$this->a->public_id => ($this->row)(true, ['um'])]);
    expect(($this->state)($this->a))->toBe(['modules' => ['extra', 'operacao'], 'features' => ['extra.um', 'operacao.painel']]);
});

it('funcionalidade em breve não é liberada, e quem já tem não perde', function () {
    $this->enable($this->b, 'extra', ['breve']);
    ($this->admin)();
    ($this->review)([$this->a->public_id => ($this->row)(true, ['breve'])])->assertSessionHasErrors('tenants.'.$this->a->public_id.'.features.0');
    ($this->release)([$this->b->public_id => ($this->row)(true, ['um'])])->assertSessionHasNoErrors();
    expect(($this->state)($this->b)['features'])->toBe(['extra.breve', 'extra.um']);

    // Pela tela do cliente, a mesma regra.
    $this->put("http://admin.localhost/clientes/{$this->b->public_id}/modulos", ['modules' => ['extra'], 'features' => ['extra.dois']])->assertSessionHasNoErrors();
    expect(($this->state)($this->b)['features'])->toBe(['extra.breve', 'extra.dois']);
});

it('módulo sem telas não é liberado a quem não tem; quem tem mantém ou desliga', function () {
    $this->enable($this->b, 'previsto', ['diario', 'plano']);
    ($this->admin)();
    $on = ['module' => 1, 'features' => []];
    ($this->review)([$this->a->public_id => $on], 'previsto')->assertRedirect(CATALOGO.'/previsto')->assertSessionHas('status', 'Nada mudou.');
    $this->put("http://admin.localhost/clientes/{$this->a->public_id}/modulos", ['modules' => ['operacao', 'previsto']])->assertSessionHasErrors('modules.1');
    $this->post('http://admin.localhost/clientes', ['name' => 'Nova', 'subdomain' => 'nova', 'owner_email' => 'a@x.example', 'modules' => ['previsto']])->assertSessionHasErrors('modules.0');

    $this->put("http://admin.localhost/clientes/{$this->b->public_id}/modulos", ['modules' => ['previsto']])->assertSessionHasNoErrors();
    expect(($this->state)($this->b)['features'])->toBe(['previsto.diario', 'previsto.plano']);
    ($this->release)([$this->b->public_id => ['module' => 0]], 'previsto')->assertSessionHasNoErrors();
    expect(($this->state)($this->b))->toBe(['modules' => [], 'features' => []]);
});

it('o serviço também recusa, mesmo sem passar pela tela', function () {
    app(SyncEntitlements::class)->handle($this->b, ['previsto', 'extra'], ['previsto.diario', 'extra.breve', 'extra.um']);
    expect(($this->state)($this->b))->toBe(['modules' => ['extra'], 'features' => ['extra.um']]);
});

it('o que sai do catálogo some da liberação dos clientes', function () {
    $this->enable($this->b, 'previsto', ['diario']);

    // Volta ao catálogo real, como num deploy que retirou os módulos.
    app()->instance(ModuleRegistry::class, ($this->real)());
    app()->forgetScopedInstances();
    $this->syncAccess();

    expect(($this->state)($this->a))->toBe(['modules' => ['operacao'], 'features' => ['operacao.painel']])
        ->and(($this->state)($this->b))->toBe(['modules' => [], 'features' => []]);
    $this->assertDatabaseMissing('modules', ['slug' => 'extra']);
    $this->assertDatabaseMissing('features', ['slug' => 'previsto.diario']);
    $this->assertDatabaseMissing('permissions', ['slug' => 'extra.um.view']);
});

it('recusa confirmar se a liberação mudou depois da conferência', function () {
    ($this->admin)();
    $tenants = [$this->b->public_id => ($this->row)(true, ['um'])];
    preg_match('/name="seen\[[^\]]+\]" value="([^"]+)"/', ($this->review)($tenants)->getContent(), $m);
    app(SyncEntitlements::class)->handle($this->b, ['extra'], ['extra.dois']);

    $this->put(CATALOGO.'/extra/liberacao', ['tenants' => $tenants, 'seen' => [$this->b->public_id => $m[1]]])
        ->assertRedirect(CATALOGO.'/extra')->assertSessionHasErrors('tenants');
    expect(($this->state)($this->b)['features'])->toBe(['extra.dois']);
});

it('não grava mudança que não passou pela conferência', function () {
    ($this->admin)();
    $tenants = [$this->b->public_id => ($this->row)(true, ['um'])];
    $this->put(CATALOGO.'/extra/liberacao', ['tenants' => $tenants])->assertRedirect(CATALOGO.'/extra')->assertSessionHasErrors('seen');
    $this->put(CATALOGO.'/extra/liberacao', ['tenants' => $tenants, 'seen' => [$this->b->public_id => str_repeat('0', 64)]])->assertSessionHasErrors('tenants');
    expect(($this->state)($this->b)['modules'])->toBe([]);
});

it('se um cliente falha, nenhum é gravado', function () {
    ($this->admin)();
    $tenants = [$this->a->public_id => ($this->row)(false), $this->b->public_id => ($this->row)(true, ['um'])];
    preg_match_all('/name="seen\[([^\]]+)\]" value="([^"]+)"/', ($this->review)($tenants)->getContent(), $m);
    $seen = [...array_combine($m[1], $m[2]), $this->b->public_id => str_repeat('0', 64)];
    $this->put(CATALOGO.'/extra/liberacao', ['tenants' => $tenants, 'seen' => $seen])->assertSessionHasErrors('tenants');
    expect(($this->state)($this->a)['modules'])->toBe(['extra', 'operacao']);
});

it('erro volta para uma página que existe', function () {
    ($this->admin)();
    $this->from(CATALOGO.'/operacao/liberacao')->followingRedirects()->put(CATALOGO.'/operacao/liberacao', [])->assertOk()->assertSee('Liberação por cliente');
    $this->from(CATALOGO.'/operacao/liberacao')->followingRedirects()->post(CATALOGO.'/operacao/liberacao', [])->assertOk();
});

it('cliente inexistente é ignorado', function () {
    ($this->admin)();
    ($this->review)(['01AAAAAAAAAAAAAAAAAAAAAAAA' => ($this->row)(true, ['um'])])->assertSessionHas('status', 'Nada mudou.');
});

it('audita na plataforma e no cliente alterado', function () {
    ($this->admin)();
    ($this->release)([$this->a->public_id => ($this->row)(true, ['um', 'dois']), $this->b->public_id => ($this->row)(true, ['um'])]);
    $this->assertDatabaseCount('audit_logs', 3); // login da plataforma, cliente e plataforma
    $this->assertDatabaseHas('audit_logs', ['tenant_id' => null, 'action' => 'platform.tenant.entitlements', 'resource_id' => $this->b->public_id]);
    expect(($this->in)($this->b, fn () => AuditLog::query()->sole()->action))->toBe('tenant.entitlements.updated')
        ->and(($this->in)($this->a, fn () => AuditLog::query()->count()))->toBe(0);
});

it('a Operação tem as duas linhas prontas e o Acompanhamento, os cinco submódulos e a Pré-anamnese, os três; os vindos dos sistemas externos têm um painel cada', function () {
    $ready = array_map(fn ($m) => count(array_filter($m->features, fn ($f) => $f['available'])), ($this->real)()->business());
    expect($ready)->toEqual(['acompanhamento' => 5, 'bonificacoes' => 1, 'operacao' => 30, 'painelcomercial' => 1, 'painelcontrole' => 1, 'preanamnese' => 3, 'precificacao' => 1, 'processos' => 1, 'scripts' => 1]);
});

it('não muda funcionalidades prontas de outro módulo', function () {
    $release = app(ModuleRelease::class);
    $module = app(ModuleRegistry::class)->get('extra');
    $input = [$this->a->public_id => ['module' => true, 'features' => ['extra.dois']]];
    $release->apply($module, $input, [$this->a->public_id => $release->plan($module, $input)[0]->fingerprint]);

    expect(($this->state)($this->a))->toBe(['modules' => ['extra', 'operacao'], 'features' => ['extra.dois', 'operacao.painel']]);
});
