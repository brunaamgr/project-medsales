<?php

namespace Tests;

use App\Core\Features\Models\Feature;
use App\Core\Features\Models\TenantFeature;
use App\Core\Modules\Entitlements;
use App\Core\Modules\Models\Module;
use App\Core\Modules\Models\TenantModule;
use App\Core\Modules\ModuleRegistry;
use App\Core\Permissions\AccessResolver;
use App\Core\Permissions\AccessSynchronizer;
use App\Core\Roles\Models\Role;
use App\Core\Tenancy\Models\Tenant;
use App\Core\Tenancy\TenantContext;
use App\Core\Users\Models\Membership;
use App\Core\Users\Models\User;
use App\Modules\Operacao\Legado\Telas;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    /** Cada request recarrega o usuário da sessão, como em produção. */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        app('auth')->forgetGuards();

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }

    protected function context(): TenantContext
    {
        return app(TenantContext::class);
    }

    protected function access(): AccessResolver
    {
        app(AccessResolver::class)->flush();
        app(Entitlements::class)->flush();

        return app(AccessResolver::class);
    }

    protected function syncAccess(): void
    {
        app(AccessSynchronizer::class)->sync();
    }

    /**
     * Soma ao catálogo os módulos de teste (tests/Fixtures/Modules): "extra", com uma funcionalidade
     * em breve, e "previsto", sem telas. Cobrem regras que nenhum módulo real exercita hoje.
     */
    protected function withFixtureModules(): void
    {
        app()->instance(ModuleRegistry::class, new ModuleRegistry([
            app_path('Core/module.php'),
            ...(glob(app_path('Modules/*/module.php')) ?: []),
            ...(glob(base_path('tests/Fixtures/Modules/*/module.php')) ?: []),
        ]));
        app()->forgetScopedInstances();
        $this->syncAccess();
    }

    protected function tenant(string $slug): Tenant
    {
        return Tenant::query()->create(['name' => ucfirst($slug), 'slug' => $slug, 'subdomain' => $slug]);
    }

    protected function member(Tenant $tenant, ?string $role = null, ?User $user = null, string $status = 'active'): User
    {
        $user ??= User::factory()->create();

        $this->context()->run($tenant, function () use ($user, $role, $status): void {
            $membership = Membership::query()->create(['user_id' => $user->id, 'status' => $status]);

            if ($role !== null) {
                $membership->assignRole(Role::system($role));
            }
        });

        return $user;
    }

    /**
     * Liga o módulo (e, como a plataforma, os módulos de que ele depende) e as funcionalidades pedidas.
     *
     * @param  list<string>  $features
     */
    protected function enable(Tenant $tenant, string $module, array $features = []): void
    {
        $this->context()->run($tenant, function () use ($module, $features): void {
            foreach (app(ModuleRegistry::class)->get($module)->dependencies as $dependency) {
                if ($dependency !== ModuleRegistry::CORE) {
                    TenantModule::query()->updateOrCreate(['module_id' => Module::query()->where('slug', $dependency)->sole()->id], ['enabled' => true]);
                }
            }

            TenantModule::query()->updateOrCreate(['module_id' => Module::query()->where('slug', $module)->sole()->id], ['enabled' => true]);

            foreach ($features as $feature) {
                TenantFeature::query()->create(['feature_id' => Feature::query()->where('slug', "{$module}.{$feature}")->sole()->id, 'enabled' => true]);
            }
        });
    }

    /**
     * Liga uma linha da Operação inteira (ADR 0018): o painel e todos os cards dela, como era o painel antes.
     *
     * @param  'mychelle'|'pinhabel'  $linha
     * @param  list<string>  $extras  outras funcionalidades do módulo
     */
    protected function enableOperacao(Tenant $tenant, string $linha, array $extras = []): void
    {
        $telas = $linha === 'mychelle' ? Telas::funcionalidades() : \App\Modules\Operacao\Pinhabel\Legado\Telas::funcionalidades();
        $this->enable($tenant, 'operacao', [$linha === 'mychelle' ? 'painel' : 'pinhabel_painel', ...array_keys($telas), ...$extras]);
    }

    /**
     * Liga o Acompanhamento (ADR 0019): os submódulos pedidos, ou todos. A Operação · linha Mychelle
     * (base e Agendamentos) precisa estar ligada antes, senão nenhum submódulo vale.
     *
     * @param  list<string>|null  $telas
     */
    protected function enableAcompanhamento(Tenant $tenant, ?array $telas = null): void
    {
        $this->enable($tenant, 'acompanhamento', $telas ?? array_keys(\App\Modules\Acompanhamento\Telas::TELAS));
    }

    /**
     * Liga a Pré-anamnese (ADR 0020): os submódulos pedidos, ou os três.
     *
     * @param  list<string>|null  $submodulos
     */
    protected function enablePreAnamnese(Tenant $tenant, ?array $submodulos = null): void
    {
        $this->enable($tenant, 'preanamnese', $submodulos ?? ['formulario', 'respostas', 'editor']);
    }

    /** Liga os módulos que vieram dos sistemas externos (ADR 0021); cada um tem uma funcionalidade só. */
    protected function enableExternos(Tenant $tenant, string ...$modulos): void
    {
        foreach ($modulos as $modulo) {
            $this->enable($tenant, $modulo, ['painel']);
        }
    }

    /** Liga funcionalidades pelo slug completo, inclusive as do núcleo (que não tem linha de módulo). */
    protected function enableFeatures(Tenant $tenant, string ...$features): void
    {
        $this->context()->run($tenant, function () use ($features): void {
            foreach ($features as $feature) {
                TenantFeature::query()->updateOrCreate(['feature_id' => Feature::query()->where('slug', $feature)->sole()->id], ['enabled' => true]);
            }
        });
    }

    protected function login(Tenant $tenant, User $user): void
    {
        $this->post($this->url($tenant, '/login'), ['login' => $user->email, 'password' => 'senha-de-teste-123'])
            ->assertRedirect($this->url($tenant, '/'));
    }

    protected function url(Tenant $tenant, string $path = '/'): string
    {
        return "http://{$tenant->subdomain}.localhost".($path === '/' ? '' : $path);
    }
}
