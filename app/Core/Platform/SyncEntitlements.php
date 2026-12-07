<?php

namespace App\Core\Platform;

use App\Core\Audit\AuditLogger;
use App\Core\Features\Models\Feature;
use App\Core\Features\Models\TenantFeature;
use App\Core\Modules\Entitlements;
use App\Core\Modules\Models\Module;
use App\Core\Modules\Models\TenantModule;
use App\Core\Modules\ModuleRegistry;
use App\Core\Tenancy\Models\Tenant;
use App\Core\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

final readonly class SyncEntitlements
{
    public function __construct(
        private TenantContext $context,
        private ModuleRegistry $registry,
        private Entitlements $entitlements,
        private AuditLogger $audit,
    ) {}

    /**
     * O que ainda não foi construído não é liberado; quem já tinha não perde ao salvar.
     *
     * @param  list<string>  $modules
     * @param  list<string>  $features  no formato modulo.funcionalidade
     */
    public function handle(Tenant $tenant, array $modules, array $features): void
    {
        DB::transaction(function () use ($tenant, $modules, $features): void {
            [$before, $after] = $this->context->run($tenant, function () use ($modules, $features): array {
                $before = $this->snapshot();
                [$modules, $features] = $this->withDependencies($modules, $features, $before);
                $features = $this->withNeeds($modules, $features);
                $moduleIds = Module::query()->pluck('id', 'slug');
                $featureIds = Feature::query()->pluck('id', 'slug');

                foreach ($this->registry->releasable() as $slug => $manifest) {
                    // O núcleo está sempre ativo; só as funcionalidades dele são liberadas.
                    $enabled = $slug === ModuleRegistry::CORE || (in_array($slug, $modules, true)
                        && ($manifest->isAvailable() || in_array($slug, $before['modules'], true)));

                    if ($slug !== ModuleRegistry::CORE) {
                        TenantModule::query()->updateOrCreate(['module_id' => $moduleIds[$slug]], ['enabled' => $enabled]);
                    }

                    $wanted = [];
                    foreach ($manifest->features as $feature => $meta) {
                        if ($enabled && in_array($feature, $meta['available'] ? $features : $before['features'], true)) {
                            $wanted[] = $feature;
                        }
                    }

                    $wanted = $manifest->withRequirements($wanted);
                    foreach (array_keys($manifest->features) as $feature) {
                        TenantFeature::query()->updateOrCreate(['feature_id' => $featureIds[$feature]], ['enabled' => in_array($feature, $wanted, true)]);
                    }
                }

                $this->entitlements->flush();
                $after = $this->snapshot();

                // O cliente também enxerga a mudança na própria auditoria.
                $this->audit->record('tenant.entitlements.updated', before: $before, after: $after);

                return [$before, $after];
            });

            $this->audit->record('platform.tenant.entitlements', $tenant, $before, $after);
        });
    }

    /**
     * Módulo ligado leva junto os módulos de que depende (declarados em `dependencies` no manifesto).
     * Dependência que estava desligada entra com as funcionalidades padrão dela.
     *
     * @param  list<string>  $modules
     * @param  list<string>  $features
     * @param  array{modules: list<string>, features: list<string>}  $before
     * @return array{0: list<string>, 1: list<string>}
     */
    private function withDependencies(array $modules, array $features, array $before): array
    {
        $queue = $modules;

        while (($slug = array_shift($queue)) !== null) {
            if (! $this->registry->has($slug)) {
                continue;
            }

            foreach ($this->registry->get($slug)->dependencies as $dependency) {
                if ($dependency === ModuleRegistry::CORE || in_array($dependency, $modules, true)) {
                    continue;
                }

                $modules[] = $queue[] = $dependency;
                $own = array_keys($this->registry->get($dependency)->features);

                // Já estava ligada: mantém o que tinha. Estava desligada: entra com as funcionalidades padrão.
                $keep = in_array($dependency, $before['modules'], true)
                    ? array_intersect($before['features'], $own)
                    : array_keys(array_filter($this->registry->get($dependency)->features, fn (array $f): bool => $f['default'] && $f['available']));
                $features = array_values(array_unique([...$features, ...$keep]));
            }
        }

        return [$modules, $features];
    }

    /**
     * ADR 0019: funcionalidade que exige outra de outro módulo cai se essa outra não fica ligada
     * (módulo desligado, funcionalidade fora do pedido ou sem a base dela). Repete até estabilizar.
     *
     * @param  list<string>  $modules
     * @param  list<string>  $features
     * @return list<string>
     */
    private function withNeeds(array $modules, array $features): array
    {
        do {
            $before = count($features);
            $features = array_values(array_filter($features, function (string $f) use ($modules): bool {
                $module = (string) strstr($f, '.', true);

                return $module === ModuleRegistry::CORE || in_array($module, $modules, true) || ! $this->registry->has($module);
            }));

            foreach ($this->registry->releasable() as $manifest) {
                $features = $manifest->withNeeds($manifest->withRequirements($features));
            }
        } while (count($features) !== $before);

        return $features;
    }

    /** @return array{modules: list<string>, features: list<string>} */
    public function snapshot(): array
    {
        return [
            'modules' => array_values(TenantModule::query()->where('enabled', true)->with('module')->get()->map(fn (TenantModule $m): string => $m->module->slug)->sort()->all()),
            'features' => array_values(TenantFeature::query()->where('enabled', true)->with('feature')->get()->map(fn (TenantFeature $f): string => $f->feature->slug)->sort()->all()),
        ];
    }
}
