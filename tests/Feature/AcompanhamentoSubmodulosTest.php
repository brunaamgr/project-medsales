<?php

use App\Core\Employees\AccessProfiles;
use App\Core\Employees\Profile;
use App\Core\Features\Models\Feature;
use App\Core\Features\Models\TenantFeature;
use App\Core\Modules\Exceptions\InvalidModuleManifest;
use App\Core\Modules\Models\Module;
use App\Core\Modules\ModuleManifest;
use App\Core\Modules\ModuleRegistry;
use App\Core\Permissions\Models\Permission;
use App\Core\Platform\Models\PlatformAdmin;
use App\Core\Platform\SyncEntitlements;
use App\Core\Tenancy\Models\Tenant;
use App\Core\Users\Models\User;
use App\Modules\Acompanhamento\Telas;

// AC09 (ADR 0019): o Acompanhamento é um módulo próprio; cada tela é um submódulo liberado por cliente,
// e a base da linha Mychelle exige a Operação · linha Mychelle (painel e Agendamentos).

beforeEach(function () {
    $this->syncAccess();
    $this->a = $this->tenant('alfa');
    $this->owner = $this->member($this->a, 'tenant_owner');
    $this->contexto = function (string $html): array {
        preg_match('/window\.AC_CONTEXTO = (\{.*?\});<\/script>/', $html, $m);

        return json_decode($m[1], true);
    };
    $this->snapshot = fn (Tenant $tenant): array => $this->context()->run($tenant, fn () => app(SyncEntitlements::class)->snapshot());
    $this->api = fn (string $acao, array $dados = []) => $this->postJson($this->url($this->a, '/operacao/acompanhamento/api'), ['acao' => $acao, 'dados' => $dados]);
    // Uma tela de cada submódulo (o caminho do legado, sem o /painel).
    $this->telas = ['painel' => '', 'pacientes' => '/pacientes', 'atendimento' => '/pacientes/nova', 'ficha' => '/pacientes/01JAAAAAAAAAAAAAAAAAAAAAAA', 'configuracoes' => '/configuracoes'];
});

/** A tela e as bases dela, até o painel. */
function comBases(string $tela): array
{
    $lista = [];
    for ($t = $tela; $t !== null; $t = Telas::TELAS[$t]['requires']) {
        $lista[] = $t;
    }

    return array_reverse($lista);
}

it('cada submódulo liberado sozinho (com as bases) abre a tela dele; os outros não existem', function (string $tela) {
    $this->enableOperacao($this->a, 'mychelle');
    $this->enableAcompanhamento($this->a, comBases($tela));
    $this->login($this->a, $this->owner);

    $html = (string) $this->get($this->url($this->a, '/operacao/acompanhamento/painel'.$this->telas[$tela]))->assertOk()->getContent();
    expect(($this->contexto)($html)['telas'])->toEqualCanonicalizing(comBases($tela));

    foreach (array_diff(array_keys($this->telas), comBases($tela)) as $outra) {
        $this->get($this->url($this->a, '/operacao/acompanhamento/painel'.$this->telas[$outra]))->assertNotFound();
    }
})->with(array_keys(Telas::TELAS));

it('a ação de uma tela pede o submódulo dela, mesmo com a permissão no perfil', function () {
    $this->enableOperacao($this->a, 'mychelle');
    $this->enableAcompanhamento($this->a, ['painel']);
    $this->login($this->a, $this->owner);

    ($this->api)('molde.carregar')->assertOk();
    ($this->api)('pacientes.inserir', ['nome' => 'Paciente Sintética'])->assertForbidden();
    ($this->api)('ficha.carregar', ['id' => '01JAAAAAAAAAAAAAAAAAAAAAAA'])->assertForbidden();
    ($this->api)('tiposAtendimento.criar', ['nome' => 'Retorno'])->assertForbidden();
    ($this->api)('novoAtendimento.executar', [])->assertForbidden();
});

it('sem a Operação · linha Mychelle, o Acompanhamento não vale nem é liberado', function () {
    // Liberado no banco, mas sem Agendamentos da Operação: nada abre.
    $this->enable($this->a, 'operacao', ['painel']);
    $this->enableAcompanhamento($this->a);
    $this->login($this->a, $this->owner);
    $this->get($this->url($this->a, '/operacao/acompanhamento/painel'))->assertNotFound();

    // Pela plataforma: pedir o Acompanhamento sem a Operação · Mychelle não liga nada dele.
    $this->context()->run($this->a, fn () => app(SyncEntitlements::class)->handle($this->a, ['operacao', 'acompanhamento'], ['operacao.painel', 'acompanhamento.painel', 'acompanhamento.pacientes']));
    expect(($this->snapshot)($this->a)['features'])->toBe(['operacao.painel']);

    // Com Agendamentos, liga.
    $this->context()->run($this->a, fn () => app(SyncEntitlements::class)->handle($this->a, ['operacao', 'acompanhamento'], ['operacao.painel', 'operacao.agendamentos', 'acompanhamento.painel', 'acompanhamento.pacientes']));
    expect(($this->snapshot)($this->a)['features'])->toBe(['acompanhamento.pacientes', 'acompanhamento.painel', 'operacao.agendamentos', 'operacao.painel']);
});

it('o manifesto declara a linha, as bases e o que exige da Operação', function () {
    $manifest = app(ModuleRegistry::class)->get('acompanhamento');

    expect($manifest->urlPrefix())->toBe('operacao/acompanhamento')
        ->and(array_keys($manifest->groups))->toBe(['mychelle'])
        ->and(array_keys($manifest->features))->toBe(['acompanhamento.painel', 'acompanhamento.pacientes', 'acompanhamento.atendimento', 'acompanhamento.ficha', 'acompanhamento.configuracoes'])
        ->and($manifest->features['acompanhamento.painel']['needs'])->toBe(['operacao.painel', 'operacao.agendamentos'])
        ->and($manifest->features['acompanhamento.ficha']['requires'])->toBe('acompanhamento.pacientes')
        ->and(isset(app(ModuleRegistry::class)->get('operacao')->features['operacao.acompanhamento']))->toBeFalse();

    // needs só aponta para módulo de que este depende.
    expect(fn () => ModuleManifest::fromArray(['slug' => 'x', 'name' => 'X', 'dependencies' => ['core'], 'features' => ['a' => ['name' => 'A', 'needs' => ['operacao.painel']]]], '/tmp'))
        ->toThrow(InvalidModuleManifest::class, 'needs');
});

it('migra quem tinha o Acompanhamento dentro da Operação: módulo, os cinco submódulos e os perfis', function () {
    // Estado de antes do ADR 0019: funcionalidade operacao.acompanhamento e as permissões operacao.acompanhamento*.
    $operacao = Module::query()->where('slug', 'operacao')->sole();
    $velha = Feature::query()->create(['slug' => 'operacao.acompanhamento', 'module_id' => $operacao->id, 'name' => 'Acompanhamento · Mychelle']);
    $permVelha = Permission::query()->create(['slug' => 'operacao.acompanhamento_config.manage', 'module' => 'operacao', 'feature' => 'operacao.acompanhamento', 'description' => 'Configurações']);
    Feature::query()->where('slug', 'like', 'acompanhamento.%')->delete();

    $this->enableOperacao($this->a, 'mychelle');
    $this->context()->run($this->a, function () use ($velha, $permVelha): void {
        TenantFeature::query()->create(['feature_id' => $velha->id, 'enabled' => true]);
        app(AccessProfiles::class)->role(Profile::Adm)->permissions()->syncWithoutDetaching([$permVelha->id => ['scope' => 'unit']]);
    });

    $this->syncAccess();

    $estado = ($this->snapshot)($this->a);
    expect($estado['modules'])->toBe(['acompanhamento', 'operacao'])
        ->and(array_values(array_filter($estado['features'], fn (string $f): bool => str_starts_with($f, 'acompanhamento.'))))
        ->toEqualCanonicalizing(array_map(fn (string $t): string => "acompanhamento.{$t}", array_keys(Telas::TELAS)));
    expect(Feature::query()->where('slug', 'operacao.acompanhamento')->exists())->toBeFalse()
        ->and(Permission::query()->where('slug', 'operacao.acompanhamento_config.manage')->exists())->toBeFalse();

    $adm = $this->context()->run($this->a, fn () => app(AccessProfiles::class)->role(Profile::Adm)->permissions()->where('slug', 'acompanhamento.configuracoes.manage')->first());
    expect($adm?->getRelationValue('pivot')?->getAttribute('scope'))->toBe('unit');
});

it('a plataforma mostra o Acompanhamento por linha e o que ele exige da Operação', function () {
    $admin = User::factory()->create();
    PlatformAdmin::query()->create(['user_id' => $admin->id, 'status' => 'active']);
    $this->post('http://admin.localhost/login', ['login' => $admin->email, 'password' => 'senha-de-teste-123']);

    $this->get("http://admin.localhost/clientes/{$this->a->public_id}")->assertOk()
        ->assertSeeInOrder(['Acompanhamento', 'Linha Mychelle', '0 de 5 liberados', 'Início e agenda'])
        ->assertSee('Requer Operação: Painel da Operação · Mychelle e Operação: Agendamentos · Mychelle');

    $this->get('http://admin.localhost/modulos/acompanhamento')->assertOk()
        ->assertSee('Ficha da paciente · Mychelle')->assertSee('Requer Operação: Painel da Operação · Mychelle e Operação: Agendamentos · Mychelle');

    // Na conferência, cliente sem a Operação · Mychelle não ganha nada do Acompanhamento.
    $this->post('http://admin.localhost/modulos/acompanhamento/liberacao', ['tenants' => [$this->a->public_id => ['module' => 1, 'features' => ['acompanhamento.painel']]]])
        ->assertOk()->assertDontSee('Início e agenda · Mychelle');
});
