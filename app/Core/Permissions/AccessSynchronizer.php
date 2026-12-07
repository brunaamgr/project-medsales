<?php

namespace App\Core\Permissions;

use App\Core\Features\Models\Feature;
use App\Core\Features\Models\TenantFeature;
use App\Core\Modules\Models\Module;
use App\Core\Modules\Models\TenantModule;
use App\Core\Modules\ModuleRegistry;
use App\Core\Permissions\Models\Permission;
use App\Core\Roles\Models\Role;
use App\Core\Tenancy\Models\Tenant;
use App\Core\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Espelha manifestos e papéis de sistema no banco. Idempotente. */
final readonly class AccessSynchronizer
{
    public function __construct(private ModuleRegistry $registry, private TenantContext $context) {}

    public function sync(): void
    {
        DB::transaction(function (): void {
            $this->catalog();
            $this->carryRenamed();
            $this->enforceDependencies();
            $this->prune();
            $this->roles();
        });
    }

    /**
     * Módulo ligado sem o módulo de que depende não funciona (Entitlements exige os dois).
     * Liga a dependência com as funcionalidades essenciais dela, como a plataforma faria ao salvar.
     */
    private function enforceDependencies(): void
    {
        $modules = Module::query()->pluck('id', 'slug');
        $needs = array_filter(array_map(fn ($m): array => array_values(array_diff($m->dependencies, [ModuleRegistry::CORE])), $this->registry->business()));

        if ($needs === []) {
            return;
        }

        foreach (Tenant::query()->get() as $tenant) {
            $this->context->run($tenant, function () use ($needs, $modules): void {
                $enabled = TenantModule::query()->where('enabled', true)->pluck('module_id')->all();

                foreach ($needs as $slug => $dependencies) {
                    if (! isset($modules[$slug]) || ! in_array($modules[$slug], $enabled, true)) {
                        continue;
                    }

                    foreach ($dependencies as $dependency) {
                        if (in_array($modules[$dependency], $enabled, true)) {
                            continue;
                        }

                        TenantModule::query()->updateOrCreate(['module_id' => $modules[$dependency]], ['enabled' => true]);
                        $essential = array_keys(array_filter($this->registry->get($dependency)->features, fn (array $f): bool => $f['essential']));
                        foreach (Feature::query()->whereIn('slug', $essential)->get() as $feature) {
                            TenantFeature::query()->updateOrCreate(['feature_id' => $feature->id], ['enabled' => true]);
                        }
                        $enabled[] = $modules[$dependency];
                    }
                }
            });
        }
    }

    /**
     * Funcionalidade ou permissão que mudou de nome (ou de módulo): antes de apagar o nome antigo,
     * quem tinha a antiga passa a ter a nova. Liberação por cliente e perfis dos clientes.
     */
    private function carryRenamed(): void
    {
        $renamed = array_merge(...array_values(array_map(fn ($m): array => $m->renamed, $this->registry->all())));

        if ($renamed === []) {
            return;
        }

        // Permissões: cada perfil (de sistema ou do cliente) com a antiga recebe a nova no mesmo escopo.
        $permissions = Permission::query()->whereIn('slug', [...array_keys($renamed), ...array_values($renamed)])->get()->keyBy('slug');
        foreach ($renamed as $old => $new) {
            if (! isset($permissions[$old], $permissions[$new])) {
                continue;
            }

            foreach (Role::query()->whereHas('permissions', fn ($q) => $q->whereKey($permissions[$old]->id))->with('permissions')->get() as $role) {
                $scope = $role->permissions->firstWhere('id', $permissions[$old]->id)?->getRelationValue('pivot')?->getAttribute('scope');
                $role->permissions()->syncWithoutDetaching([$permissions[$new]->id => ['scope' => $scope]]);
            }
        }

        // Funcionalidades: cliente com a antiga ligada passa a ter o módulo novo e a nova ligada.
        $features = Feature::query()->whereIn('slug', [...array_keys($renamed), ...array_values($renamed)])->get()->keyBy('slug');
        $pairs = array_filter($renamed, fn (string $new, string $old): bool => isset($features[$old], $features[$new]), ARRAY_FILTER_USE_BOTH);

        if ($pairs === []) {
            return;
        }

        foreach (Tenant::query()->get() as $tenant) {
            $this->context->run($tenant, function () use ($pairs, $features): void {
                foreach ($pairs as $old => $new) {
                    if (! TenantFeature::query()->where('feature_id', $features[$old]->id)->where('enabled', true)->exists()) {
                        continue;
                    }

                    TenantModule::query()->updateOrCreate(['module_id' => $features[$new]->module_id], ['enabled' => true]);
                    TenantFeature::query()->updateOrCreate(['feature_id' => $features[$new]->id], ['enabled' => true]);
                }
            });
        }
    }

    private function catalog(): void
    {
        foreach ($this->registry->all() as $manifest) {
            $module = Module::query()->updateOrCreate(
                ['slug' => $manifest->slug],
                ['name' => $manifest->name, 'version' => $manifest->version],
            );

            foreach ($manifest->features as $slug => $feature) {
                $row = Feature::query()->updateOrCreate(['slug' => $slug], ['module_id' => $module->id, 'name' => $feature['name']]);

                if ($row->wasRecentlyCreated && $feature['essential']) {
                    $this->enableForCurrentTenants($row);
                }

                if ($row->wasRecentlyCreated && $feature['inherits'] !== null) {
                    $this->inherit($row, $feature['inherits']);
                }
            }

            foreach ($manifest->permissions as $slug => $permission) {
                Permission::query()->updateOrCreate(['slug' => $slug], [
                    'module' => $manifest->slug,
                    'feature' => $permission['feature'],
                    'description' => $permission['description'],
                ]);
            }
        }
    }

    /**
     * O que saiu dos manifestos deixa de existir: permissões (inclusive nos perfis dos clientes),
     * funcionalidades e módulos (inclusive a liberação de cada cliente).
     */
    private function prune(): void
    {
        $manifests = $this->registry->all();
        $known = array_merge(...array_values(array_map(fn ($m): array => array_keys($m->permissions), $manifests)));
        Permission::query()->whereNotIn('slug', $known)->delete();

        $features = Feature::query()->whereNotIn('slug', array_merge(...array_values(array_map(fn ($m): array => array_keys($m->features), $manifests))))->pluck('id')->all();
        $modules = Module::query()->whereNotIn('slug', array_keys($manifests))->pluck('id')->all();

        if ($features === [] && $modules === []) {
            return;
        }

        // A liberação é por cliente; apaga dentro do contexto de cada um.
        foreach (Tenant::query()->get() as $tenant) {
            $this->context->run($tenant, function () use ($features, $modules): void {
                TenantFeature::query()->whereIn('feature_id', $features)->delete();
                TenantModule::query()->whereIn('module_id', $modules)->delete();
            });
        }

        Feature::query()->whereIn('id', $features)->delete();
        Feature::query()->whereIn('module_id', $modules)->delete();
        Module::query()->whereIn('id', $modules)->delete();
    }

    /**
     * Funcionalidade nova que herda de outra (ADR 0018): quem tem a outra ligada ganha o módulo e esta ligados.
     * Roda antes do prune, então a outra ainda existe mesmo que tenha saído do manifesto.
     */
    private function inherit(Feature $feature, string $from): void
    {
        $source = Feature::query()->where('slug', $from)->first();

        if ($source === null) {
            return;
        }

        foreach (Tenant::query()->get() as $tenant) {
            $this->context->run($tenant, function () use ($feature, $source): void {
                if (TenantFeature::query()->where('feature_id', $source->id)->where('enabled', true)->exists()) {
                    TenantModule::query()->updateOrCreate(['module_id' => $feature->module_id], ['enabled' => true]);
                    TenantFeature::query()->updateOrCreate(['feature_id' => $feature->id], ['enabled' => true]);
                }
            });
        }
    }

    private function enableForCurrentTenants(Feature $feature): void
    {
        foreach (Tenant::query()->get() as $tenant) {
            $this->context->run($tenant, function () use ($feature): void {
                if (TenantModule::query()->where('module_id', $feature->module_id)->where('enabled', true)->exists()) {
                    TenantFeature::query()->updateOrCreate(['feature_id' => $feature->id], ['enabled' => true]);
                }
            });
        }
    }

    private function roles(): void
    {
        $ids = Permission::query()->pluck('id', 'slug')->all();

        foreach (config()->array('roles') as $slug => $definition) {
            $role = Role::query()->whereNull('tenant_id')->where('slug', $slug)->first() ?? new Role;
            $role->forceFill([
                'slug' => $slug,
                'name' => $definition['name'],
                'access_level' => $definition['level'],
                'is_system' => true,
            ])->save();

            $grants = [];
            if (isset($definition['grants_all_except'])) {
                foreach (array_diff_key($ids, array_flip($definition['grants_all_except'])) as $id) {
                    $grants[$id] = ['scope' => Scope::Tenant->value];
                }
            }

            foreach ($definition['grants'] as $scope => $permissions) {
                Scope::from($scope);

                foreach ($permissions as $permission) {
                    $id = $ids[$permission] ?? throw new InvalidArgumentException("Permissão inexistente: {$permission}.");
                    $grants[$id] = ['scope' => $scope];
                }
            }

            $role->permissions()->sync($grants);
        }
    }
}
