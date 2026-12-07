<?php

use App\Core\Employees\AccessProfiles;
use App\Core\Employees\Profile;
use App\Core\Features\Models\Feature;
use App\Core\Features\Models\TenantFeature;
use App\Core\Modules\Models\Module;
use App\Core\Modules\ModuleRegistry;
use App\Core\Permissions\Models\Permission;
use App\Core\Platform\Models\PlatformAdmin;
use App\Core\Platform\SyncEntitlements;
use App\Core\Tenancy\Models\Tenant;
use App\Core\Users\Models\User;
use Illuminate\Support\Facades\Storage;

// PN02 (ADR 0020): a Pré-anamnese é um módulo próprio, sem a Operação, com três submódulos:
// Formulário da paciente (base), Respostas (requer o formulário) e Editor de perguntas (requer as Respostas).

beforeEach(function () {
    Storage::fake('local');
    $this->syncAccess();
    $this->a = $this->tenant('alfa');
    $this->owner = $this->member($this->a, 'tenant_owner');
    $this->snapshot = fn (Tenant $tenant): array => $this->context()->run($tenant, fn () => app(SyncEntitlements::class)->snapshot());
    $this->api = fn (string $acao, array $dados = []) => $this->postJson($this->url($this->a, '/operacao/pre-anamnese/api'), ['acao' => $acao, 'dados' => $dados]);
});

it('só o formulário: a página pública abre sem login e sem a Operação; as Respostas não existem', function () {
    $this->enablePreAnamnese($this->a, ['formulario']);

    $this->get($this->url($this->a, '/pre-anamnese'))->assertOk();

    $this->login($this->a, $this->owner);
    $this->get($this->url($this->a, '/operacao/pre-anamnese'))->assertNotFound();
    ($this->api)('lista')->assertNotFound();
    $this->get($this->url($this->a, '/'))->assertOk()->assertDontSee('Pré-anamnese');
});

it('formulário e Respostas, sem o Editor: vê as respostas, a engrenagem some e salvar perguntas é negado', function () {
    $this->enablePreAnamnese($this->a, ['formulario', 'respostas']);
    $this->login($this->a, $this->owner);

    $html = (string) $this->get($this->url($this->a, '/operacao/pre-anamnese'))->assertOk()->getContent();
    expect($html)->toContain('"podeEditar":false')->toContain('id="btnConfig" hidden');
    ($this->api)('lista')->assertOk();
    ($this->api)('config.salvar', ['dados' => []])->assertForbidden();
});

it('com o Editor, a dona edita as perguntas', function () {
    $this->enablePreAnamnese($this->a);
    $this->login($this->a, $this->owner);

    expect((string) $this->get($this->url($this->a, '/operacao/pre-anamnese'))->getContent())->toContain('"podeEditar":true');
});

it('sem a Operação, o Voltar das Respostas leva ao Início do painel; o menu e o Início mostram a Pré-anamnese', function () {
    $this->enablePreAnamnese($this->a);
    $this->login($this->a, $this->owner);

    expect((string) $this->get($this->url($this->a, '/operacao/pre-anamnese'))->getContent())
        ->toContain('<a href="/" class="topbar-back">← Voltar</a>');
    $this->get($this->url($this->a, '/'))->assertOk()->assertSee('Pré-anamnese')->assertDontSee('Gestão Operacional');
});

it('submódulo sem a base não vale nem é liberado', function () {
    // Liberado no banco sem o formulário: as Respostas não abrem.
    $this->enable($this->a, 'preanamnese', ['respostas', 'editor']);
    $this->login($this->a, $this->owner);
    $this->get($this->url($this->a, '/operacao/pre-anamnese'))->assertNotFound();

    // Pela plataforma: pedir o Editor sem as Respostas não liga o Editor.
    $this->context()->run($this->a, fn () => app(SyncEntitlements::class)->handle($this->a, ['preanamnese'], ['preanamnese.formulario', 'preanamnese.editor']));
    expect(($this->snapshot)($this->a)['features'])->toBe(['preanamnese.formulario']);
});

it('o manifesto declara os três submódulos, sem linha e sem depender da Operação', function () {
    $manifest = app(ModuleRegistry::class)->get('preanamnese');

    expect($manifest->dependencies)->toBe(['core'])
        ->and($manifest->urlPrefix())->toBe('operacao/pre-anamnese')
        ->and(array_keys($manifest->features))->toBe(['preanamnese.formulario', 'preanamnese.respostas', 'preanamnese.editor'])
        ->and($manifest->features['preanamnese.respostas']['requires'])->toBe('preanamnese.formulario')
        ->and($manifest->features['preanamnese.editor']['requires'])->toBe('preanamnese.respostas')
        ->and(isset(app(ModuleRegistry::class)->get('operacao')->features['operacao.preanamnese']))->toBeFalse();
});

it('migra quem tinha a Pré-anamnese na Operação: módulo, os três submódulos e os perfis', function () {
    // Estado de antes do ADR 0020: funcionalidade operacao.preanamnese e as permissões operacao.preanamnese.*.
    $operacao = Module::query()->where('slug', 'operacao')->sole();
    $velha = Feature::query()->create(['slug' => 'operacao.preanamnese', 'module_id' => $operacao->id, 'name' => 'Pré-anamnese']);
    $permVelha = Permission::query()->create(['slug' => 'operacao.preanamnese.manage', 'module' => 'operacao', 'feature' => 'operacao.preanamnese', 'description' => 'Editar perguntas']);
    Feature::query()->where('slug', 'like', 'preanamnese.%')->delete();

    $this->enableOperacao($this->a, 'mychelle');
    $this->context()->run($this->a, function () use ($velha, $permVelha): void {
        TenantFeature::query()->create(['feature_id' => $velha->id, 'enabled' => true]);
        app(AccessProfiles::class)->role(Profile::Adm)->permissions()->syncWithoutDetaching([$permVelha->id => ['scope' => 'unit']]);
    });

    $this->syncAccess();

    $estado = ($this->snapshot)($this->a);
    expect($estado['modules'])->toBe(['operacao', 'preanamnese'])
        ->and(array_values(array_filter($estado['features'], fn (string $f): bool => str_starts_with($f, 'preanamnese.'))))
        ->toEqualCanonicalizing(['preanamnese.formulario', 'preanamnese.respostas', 'preanamnese.editor']);
    expect(Feature::query()->where('slug', 'operacao.preanamnese')->exists())->toBeFalse()
        ->and(Permission::query()->where('slug', 'operacao.preanamnese.manage')->exists())->toBeFalse();

    $adm = $this->context()->run($this->a, fn () => app(AccessProfiles::class)->role(Profile::Adm)->permissions()->where('slug', 'preanamnese.editor.manage')->first());
    expect($adm?->getRelationValue('pivot')?->getAttribute('scope'))->toBe('unit');
});

it('a plataforma mostra a Pré-anamnese com os três submódulos', function () {
    $admin = User::factory()->create();
    PlatformAdmin::query()->create(['user_id' => $admin->id, 'status' => 'active']);
    $this->post('http://admin.localhost/login', ['login' => $admin->email, 'password' => 'senha-de-teste-123']);

    $this->get("http://admin.localhost/clientes/{$this->a->public_id}")->assertOk()
        ->assertSeeInOrder(['Pré-anamnese', 'Formulário da paciente', 'Respostas', 'Editor de perguntas']);
    $this->get('http://admin.localhost/modulos/preanamnese')->assertOk()->assertSee('Editor de perguntas');
});
