<?php

use App\Core\Employees\AccessProfiles;
use App\Core\Employees\Profile;
use App\Core\Features\Models\Feature;
use App\Core\Features\Models\TenantFeature;
use App\Core\Modules\Models\Module;
use App\Core\Modules\Models\TenantModule;
use App\Core\Modules\ModuleRegistry;
use App\Core\Permissions\Models\Permission;
use App\Core\Platform\SyncEntitlements;
use App\Core\Tenancy\Models\Tenant;
use App\Modules\Operacao\Legado\Telas;
use App\Modules\Operacao\Pinhabel\Legado\Telas as TelasPinhabel;

// OP10 (ADR 0018): uma Operação só, cada card do hub é um submódulo liberado por cliente.

beforeEach(function () {
    $this->syncAccess();
    $this->a = $this->tenant('alfa');
    $this->owner = $this->member($this->a, 'tenant_owner');
    $this->contexto = function (string $html): array {
        preg_match('/window\.OP_CONTEXTO = (\{.*?\});<\/script>/', $html, $m);

        return json_decode($m[1], true);
    };
    $this->snapshot = fn (Tenant $tenant): array => $this->context()->run($tenant, fn () => app(SyncEntitlements::class)->snapshot());
});

it('cada card da linha Mychelle liberado sozinho aparece e abre; os outros não existem', function (string $tela) {
    $this->enable($this->a, 'operacao', ['painel', Telas::funcionalidade($tela)]);
    $this->login($this->a, $this->owner);

    $ctx = ($this->contexto)((string) $this->get($this->url($this->a, '/operacao'))->assertOk()->getContent());
    expect($ctx['telas'])->toBe([$tela]);

    $this->get($this->url($this->a, '/operacao/'.Telas::TELAS[$tela]['pagina']))->assertOk();
    $outra = collect(Telas::TELAS)->except($tela)->first();
    $this->get($this->url($this->a, '/operacao/'.$outra['pagina']))->assertNotFound();
})->with(array_keys(Telas::TELAS));

it('cada card da linha Pinhabel liberado sozinho aparece e abre; os outros não existem', function (string $tela) {
    $pai = TelasPinhabel::PAI[$tela] ?? null;
    $this->enable($this->a, 'operacao', ['pinhabel_painel', ...($pai ? [TelasPinhabel::funcionalidade($pai)] : []), TelasPinhabel::funcionalidade($tela)]);
    $this->login($this->a, $this->owner);

    $ctx = ($this->contexto)((string) $this->get($this->url($this->a, '/operacao/pinhabel'))->assertOk()->getContent());
    $esperadas = array_values(array_map(fn (string $t): string => TelasPinhabel::TELAS[$t]['chave'], array_filter([$pai, $tela])));
    expect(array_values(array_diff($ctx['permissoes'], ['configuracoes'])))->toEqualCanonicalizing($esperadas);

    if (TelasPinhabel::TELAS[$tela]['pagina'] !== null) {
        $this->get($this->url($this->a, '/operacao/pinhabel/'.TelasPinhabel::TELAS[$tela]['pagina']))->assertOk();
    }
    $outra = collect(TelasPinhabel::TELAS)->except([$tela, $pai])->first(fn (array $t): bool => $t['pagina'] !== null);
    $this->get($this->url($this->a, '/operacao/pinhabel/'.$outra['pagina']))->assertNotFound();
})->with(array_keys(TelasPinhabel::TELAS));

it('Entradas sozinha cadastra paciente e lança, mas não usa as ações de Saídas', function () {
    $this->enable($this->a, 'operacao', ['painel', 'entradas']);
    $this->login($this->a, $this->owner);

    $this->postJson($this->url($this->a, '/operacao/api'), ['acao' => 'cadastrarPaciente', 'dados' => ['nome' => 'Paciente Sintético']])->assertOk();
    $this->postJson($this->url($this->a, '/operacao/api'), ['acao' => 'listarRecebimentos', 'dados' => []])->assertOk();
    $this->postJson($this->url($this->a, '/operacao/api'), ['acao' => 'listarDespesas', 'dados' => []])->assertForbidden();
});

it('uma linha não abre a outra', function () {
    $this->enableOperacao($this->a, 'mychelle');
    $this->login($this->a, $this->owner);

    $this->get($this->url($this->a, '/operacao'))->assertOk();
    $this->get($this->url($this->a, '/operacao/pinhabel'))->assertNotFound();
    $this->postJson($this->url($this->a, '/operacao/pinhabel/api'), ['acao' => 'listarPacientes', 'dados' => []])->assertNotFound();
});

it('card sem o painel da linha, ou sub-card sem o card principal, não é liberado', function () {
    $this->context()->run($this->a, fn () => app(SyncEntitlements::class)->handle($this->a, ['operacao'], ['operacao.entradas', 'operacao.pinhabel_painel', 'operacao.pinhabel_historico_entradas']));

    expect(($this->snapshot)($this->a)['features'])->toBe(['operacao.pinhabel_painel']);
});

it('o manifesto agrupa os submódulos por linha e cada um depende da base da linha', function () {
    $manifest = app(ModuleRegistry::class)->get('operacao');

    expect(array_keys($manifest->groups))->toBe(['mychelle', 'pinhabel'])
        ->and(collect($manifest->features)->where('group', 'mychelle')->count())->toBe(12)
        ->and(collect($manifest->features)->where('group', 'pinhabel')->count())->toBe(18)
        ->and($manifest->features['operacao.pinhabel_historico_entradas']['requires'])->toBe('operacao.pinhabel_entradas')
        ->and($manifest->features['operacao.entradas']['requires'])->toBe('operacao.painel')
        ->and($manifest->permissions['operacao.pinhabel_entradas.view']['feature'])->toBe('operacao.pinhabel_entradas')
        ->and($manifest->permissions['operacao.saidas_socios.view']['feature'])->toBe('operacao.saidas');
});

it('migra quem tinha as Operações antigas: cada cliente fica com a linha dele inteira e os perfis seguem', function () {
    $m = $this->tenant('mychelle');

    // Estado de antes do ADR 0018: módulo operacao_pinhabel com o painel; Operação da Mychelle só com o painel.
    $velho = Module::query()->create(['slug' => 'operacao_pinhabel', 'name' => 'Operação · Pinhabel', 'version' => '0.1.0']);
    $painelVelho = Feature::query()->create(['slug' => 'operacao_pinhabel.painel', 'module_id' => $velho->id, 'name' => 'Painel']);
    $permVelha = Permission::query()->create(['slug' => 'operacao_pinhabel.entradas.view', 'module' => 'operacao_pinhabel', 'feature' => 'operacao_pinhabel.painel', 'description' => 'Entradas']);
    Feature::query()->where('slug', 'like', 'operacao.%')->whereNotIn('slug', ['operacao.painel'])->delete();

    $this->context()->run($this->a, function () use ($velho, $painelVelho, $permVelha): void {
        TenantModule::query()->create(['module_id' => $velho->id, 'enabled' => true]);
        TenantFeature::query()->create(['feature_id' => $painelVelho->id, 'enabled' => true]);
        app(AccessProfiles::class)->role(Profile::Adm)->permissions()->syncWithoutDetaching([$permVelha->id => ['scope' => 'unit']]);
    });
    $this->enable($m, 'operacao', ['painel']);

    $this->syncAccess();

    $pinhabel = ($this->snapshot)($this->a);
    $linhaPinhabel = ['operacao.pinhabel_painel', ...array_map(fn (string $f): string => "operacao.{$f}", array_keys(TelasPinhabel::funcionalidades()))];
    expect($pinhabel['modules'])->toBe(['operacao'])
        ->and($pinhabel['features'])->toEqualCanonicalizing($linhaPinhabel);

    $mychelle = ($this->snapshot)($m);
    expect($mychelle['features'])->toEqualCanonicalizing(['operacao.painel', ...array_map(fn (string $f): string => "operacao.{$f}", array_keys(Telas::funcionalidades()))]);

    expect(Module::query()->where('slug', 'operacao_pinhabel')->exists())->toBeFalse()
        ->and(Permission::query()->where('slug', 'operacao_pinhabel.entradas.view')->exists())->toBeFalse();
    $adm = $this->context()->run($this->a, fn () => app(AccessProfiles::class)->role(Profile::Adm)->permissions()->where('slug', 'operacao.pinhabel_entradas.view')->first());
    expect($adm?->getRelationValue('pivot')?->getAttribute('scope'))->toBe('unit');
});
