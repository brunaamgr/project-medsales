<?php

namespace App\Core\Platform\Http;

use App\Core\Modules\ModuleManifest;
use App\Core\Modules\ModuleRegistry;
use App\Core\Platform\ModuleRelease;
use App\Core\Platform\ReleaseChange;
use App\Core\Tenancy\Models\Tenant;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Catálogo e liberação. Mostra configuração; nunca paciente, agenda ou outro dado de cliente. */
final readonly class ModuleController
{
    public function __construct(private ModuleRegistry $registry, private ModuleRelease $release) {}

    public function index(): View
    {
        $tenants = Tenant::query()->orderBy('name')->get();
        $usage = [];

        foreach ($this->registry->business() as $slug => $module) {
            $usage[$slug] = $tenants->filter(fn (Tenant $t): bool => $this->release->state($t, $module)['module'])->count();
        }

        return view('platform.modules.index', ['modules' => $this->registry->business(), 'usage' => $usage]);
    }

    public function show(Request $request, string $module): View
    {
        $manifest = $this->module($module);
        // Módulo com grupos (linhas da Operação, ADR 0018): uma linha por vez na tela (OP11).
        $linha = $request->string('linha')->toString();
        $linha = isset($manifest->groups[$linha]) ? $linha : (array_key_first($manifest->groups) ?? null);
        $daLinha = fn (array $f): bool => $linha === null || $f['group'] === $linha;
        $tenants = Tenant::query()->orderBy('name')->paginate(50);
        $states = [];

        foreach ($tenants as $tenant) {
            $states[$tenant->public_id] = $this->release->state($tenant, $manifest);
        }

        $permissions = [];
        foreach ($manifest->permissions as $permission) {
            if ($permission['feature'] === null || $daLinha($manifest->features[$permission['feature']])) {
                $permissions[$permission['feature'] ?? ''][] = $permission;
            }
        }

        return view('platform.modules.show', [
            'module' => $manifest,
            'tenants' => $tenants,
            'states' => $states,
            'permissions' => $permissions,
            'linha' => $linha,
            'features' => array_filter($manifest->features, $daLinha),
            'available' => array_filter($manifest->features, fn (array $f): bool => $f['available'] && $daLinha($f)),
            // O que o cliente tem fora da linha na tela volta escondido no envio, para não ser desligado.
            'others' => array_keys(array_filter($manifest->features, fn (array $f): bool => $f['available'] && ! $daLinha($f))),
            'dependencies' => array_map(fn (string $slug): string => $this->registry->get($slug)->name, array_diff($manifest->dependencies, [ModuleRegistry::CORE])),
        ]);
    }

    /** Mostra o que vai mudar; não grava. */
    public function review(Request $request, string $module): View|RedirectResponse
    {
        $manifest = $this->module($module);
        $input = $this->returning($manifest, fn (): array => $this->input($request, $manifest));
        $changes = $this->release->plan($manifest, $input);

        if ($changes === []) {
            return redirect()->route('platform.catalog.show', $manifest->slug)->with('status', 'Nada mudou.');
        }

        return view('platform.modules.review', [
            'module' => $manifest,
            'changes' => $changes,
            'input' => array_intersect_key($input, array_flip(array_map(fn (ReleaseChange $c): string => $c->tenant->public_id, $changes))),
        ]);
    }

    public function apply(Request $request, string $module): RedirectResponse
    {
        $manifest = $this->module($module);
        $count = $this->returning($manifest, function () use ($request, $manifest): int {
            $input = $this->input($request, $manifest);
            $seen = $request->validate(['seen' => ['required', 'array'], 'seen.*' => ['string', 'size:64']])['seen'];

            return $this->release->apply($manifest, $input, $seen);
        });

        return redirect()->route('platform.catalog.show', $manifest->slug)
            ->with('status', $count === 1 ? 'Liberação atualizada em 1 cliente.' : "Liberação atualizada em {$count} clientes.");
    }

    /**
     * A conferência só existe por envio: voltar para ela daria 405. O erro volta para o módulo.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    private function returning(ModuleManifest $module, Closure $callback): mixed
    {
        try {
            return $callback();
        } catch (ValidationException $exception) {
            throw $exception->redirectTo(route('platform.catalog.show', $module->slug));
        }
    }

    private function module(string $slug): ModuleManifest
    {
        return $this->registry->business()[$slug] ?? abort(404);
    }

    /** @return array<string, array{module: bool, features: list<string>}> */
    private function input(Request $request, ModuleManifest $module): array
    {
        $available = array_keys(array_filter($module->features, fn (array $f): bool => $f['available']));
        $data = $request->validate([
            'tenants' => ['required', 'array', 'max:50'],
            'tenants.*.module' => ['nullable', 'boolean'],
            'tenants.*.features' => ['nullable', 'array'],
            'tenants.*.features.*' => ['string', Rule::in($available)],
        ], ['tenants.*.features.*.in' => 'Funcionalidade indisponível para liberação.']);

        return array_map(fn (array $row): array => [
            'module' => (bool) ($row['module'] ?? false),
            'features' => array_values($row['features'] ?? []),
        ], $data['tenants']);
    }
}
