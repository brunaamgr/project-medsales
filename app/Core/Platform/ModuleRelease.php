<?php

namespace App\Core\Platform;

use App\Core\Modules\ModuleManifest;
use App\Core\Tenancy\Models\Tenant;
use App\Core\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Liberação de um módulo em vários clientes de uma vez. */
final readonly class ModuleRelease
{
    public function __construct(private TenantContext $context, private SyncEntitlements $entitlements) {}

    /** @return array{module: bool, features: list<string>} o que o cliente tem deste módulo */
    public function state(Tenant $tenant, ModuleManifest $module): array
    {
        $snapshot = $this->context->run($tenant, fn (): array => $this->entitlements->snapshot());

        return [
            'module' => in_array($module->slug, $snapshot['modules'], true),
            'features' => array_values(array_intersect(array_keys($module->features), $snapshot['features'])),
        ];
    }

    /**
     * Compara o pedido com o estado atual. Cliente que não veio no pedido não é tocado.
     *
     * @param  array<string, array{module: bool, features: list<string>}>  $input  por public_id
     * @return list<ReleaseChange>
     */
    public function plan(ModuleManifest $module, array $input): array
    {
        $changes = [];
        $available = array_keys(array_filter($module->features, fn (array $f): bool => $f['available']));

        foreach (Tenant::query()->whereIn('public_id', array_keys($input))->orderBy('name')->get() as $tenant) {
            $snapshot = $this->context->run($tenant, fn (): array => $this->entitlements->snapshot());
            $now = $this->state($tenant, $module);
            $wanted = $input[$tenant->public_id];
            $enabled = $wanted['module'] && ($module->isAvailable() || $now['module']);
            $chosen = array_values(array_intersect($available, $wanted['features']));

            // Ligou o módulo sem escolher nada: entram as funcionalidades padrão.
            if ($enabled && ! $now['module'] && $chosen === []) {
                $chosen = array_values(array_filter($available, fn (string $f): bool => $module->features[$f]['default']));
            }

            // Funcionalidade cuja base ficou de fora também fica.
            $chosen = $module->withRequirements($chosen);
            // ADR 0019: o que exige funcionalidade de outro módulo que o cliente não tem também fica.
            $chosen = $module->withNeeds([...$chosen, ...array_values(array_diff($snapshot['features'], array_keys($module->features)))]);
            $chosen = array_values(array_intersect($chosen, array_keys($module->features)));

            $after = $enabled ? [...$chosen, ...array_diff($now['features'], $available)] : [];
            $name = fn (string $feature): string => $module->features[$feature]['name'];
            $on = [...($enabled && ! $now['module'] ? ['Módulo '.$module->name] : []), ...array_map($name, array_values(array_diff($after, $now['features'])))];
            $off = [...(! $enabled && $now['module'] ? ['Módulo '.$module->name] : []), ...array_map($name, array_values(array_diff($now['features'], $after)))];

            if ($on !== [] || $off !== []) {
                $changes[] = new ReleaseChange($tenant, $enabled, $chosen, $on, $off, $this->fingerprint($now));
            }
        }

        return $changes;
    }

    /**
     * @param  array<string, array{module: bool, features: list<string>}>  $input
     * @param  array<string, string>  $seen  impressão do estado conferido, por public_id
     */
    public function apply(ModuleManifest $module, array $input, array $seen): int
    {
        return DB::transaction(function () use ($module, $input, $seen): int {
            $changes = $this->plan($module, $input);

            foreach ($changes as $change) {
                if (($seen[$change->tenant->public_id] ?? null) !== $change->fingerprint) {
                    throw ValidationException::withMessages(['tenants' => "A liberação de {$change->tenant->name} mudou desde a conferência. Confira de novo."]);
                }

                // Só este módulo muda; os demais seguem como estão.
                $snapshot = $this->context->run($change->tenant, fn (): array => $this->entitlements->snapshot());
                $this->entitlements->handle(
                    $change->tenant,
                    [...array_values(array_diff($snapshot['modules'], [$module->slug])), ...($change->module ? [$module->slug] : [])],
                    [...array_values(array_diff($snapshot['features'], array_keys($module->features))), ...$change->features],
                );
            }

            return count($changes);
        });
    }

    /** @param array{module: bool, features: list<string>} $state */
    private function fingerprint(array $state): string
    {
        return hash('sha256', json_encode($state, JSON_THROW_ON_ERROR));
    }
}
