<x-layouts.platform :title="$module->name" :breadcrumbs="['Módulos' => route('platform.catalog.index')]"
    :subtitle="'Versão '.$module->version.($dependencies !== [] ? ' · depende de '.implode(', ', $dependencies) : '')">
    @if ($module->platformMenu !== [])
        <x-slot:actions>
            @foreach ($module->platformMenu as $menuRoute => $menuLabel)
                <x-platform.button variant="secondary" icon="sliders" :href="route($menuRoute)">{{ $menuLabel }}</x-platform.button>
            @endforeach
        </x-slot:actions>
    @endif

    @if ($errors->any())
        <x-alert tone="error" class="mb-4">{{ $errors->first() }}</x-alert>
    @endif

    @unless ($module->isAvailable())
        <x-alert class="mb-6">Módulo previsto, ainda sem telas. Não pode ser liberado a novos clientes; quem já tem continua com ele.</x-alert>
    @endunless

    @if ($module->groups !== [])
        {{-- OP11: uma linha por vez (ADR 0018). --}}
        <nav aria-label="Linhas do módulo" class="mb-6 flex flex-wrap gap-2">
            @foreach ($module->groups as $grupo => $info)
                <a href="{{ route('platform.catalog.show', [$module->slug, 'linha' => $grupo]) }}" @if ($grupo === $linha) aria-current="page" @endif
                    @class([
                        'rounded-full px-3.5 py-1.5 text-sm font-medium ring-1 ring-inset transition',
                        'bg-brand-600 text-white ring-brand-600' => $grupo === $linha,
                        'bg-white text-stone-600 ring-stone-300 hover:bg-stone-50' => $grupo !== $linha,
                    ])>{{ $info['name'] }} <span class="opacity-75">· {{ collect($module->features)->where('group', $grupo)->count() }}</span></a>
            @endforeach
        </nav>
        @if (($module->groups[$linha]['description'] ?? '') !== '')
            <p class="-mt-3 mb-6 text-sm text-stone-600">{{ $module->groups[$linha]['description'] }}</p>
        @endif
    @endif

    <div class="space-y-6">
        <x-platform.panel title="Funcionalidades" description="Em cada cliente, o Super Adm decide quais perfis recebem essas permissões." flush>
            <x-platform.table>
                <thead><tr><th>Funcionalidade</th><th>Situação</th><th>O que as pessoas podem fazer</th></tr></thead>
                <tbody class="align-top">
                    @foreach ($features as $slug => $feature)
                        <tr>
                            <td class="font-medium text-stone-900">{{ $feature['name'] }}@if ($feature['requires'])<span class="block text-xs font-normal text-stone-500">Requer {{ $module->features[$feature['requires']]['name'] }}</span>@endif @if ($feature['needs'] !== [])<span class="block text-xs font-normal text-amber-800">Requer {{ implode(' e ', array_map(fn (string $f): string => app(\App\Core\Modules\ModuleRegistry::class)->featureLabel($f), $feature['needs'])) }}</span>@endif</td>
                            <td class="whitespace-nowrap"><span class="flex flex-wrap gap-1"><x-feature-status :feature="$feature" /></span></td>
                            <td>
                                <ul class="space-y-1 text-stone-600">
                                    @forelse ($permissions[$slug] ?? [] as $permission)
                                        <li>{{ $permission['description'] }}@if ($permission['super_only']) <x-platform.status tone="warning">só Super Adm</x-platform.status>@endif</li>
                                    @empty
                                        <li class="text-stone-400">—</li>
                                    @endforelse
                                </ul>
                            </td>
                        </tr>
                    @endforeach
                    @if (($permissions[''] ?? []) !== [])
                        <tr>
                            <td class="font-medium text-stone-900">Módulo inteiro</td><td></td>
                            <td><ul class="space-y-1 text-stone-600">@foreach ($permissions[''] as $permission)<li>{{ $permission['description'] }}</li>@endforeach</ul></td>
                        </tr>
                    @endif
                </tbody>
            </x-platform.table>
        </x-platform.panel>

        <x-platform.panel title="Liberação por cliente" description="A funcionalidade só vale com o módulo marcado. Marcar só o módulo liga as funcionalidades padrão. Desligar não apaga dados." flush>
            <form method="POST" action="{{ route('platform.catalog.review', $module->slug) }}">
                @csrf
                <x-platform.table>
                    <thead>
                        <tr><th>Cliente</th><th class="text-center">Módulo</th>@foreach ($available as $feature)<th class="text-center">{{ $linha === null ? $feature['name'] : \Illuminate\Support\Str::before($feature['name'], ' · ') }}</th>@endforeach</tr>
                    </thead>
                    <tbody>
                        @forelse ($tenants as $tenant)
                            @php($state = $states[$tenant->public_id])
                            @php($locked = ! $module->isAvailable() && ! $state['module'])
                            <tr>
                                <td>
                                    <span class="flex items-center gap-2">
                                        <a class="font-medium text-stone-900 hover:text-brand-700 hover:underline" href="{{ route('platform.tenants.show', $tenant) }}">{{ $tenant->name }}</a>
                                        @if ($tenant->status !== 'active') <x-platform.tenant-status :status="$tenant->status" /> @endif
                                    </span>
                                </td>
                                <td class="text-center">
                                    <input type="hidden" name="tenants[{{ $tenant->public_id }}][module]" value="0">
                                    @foreach (array_intersect($others, $state['features']) as $outra)
                                        <input type="hidden" name="tenants[{{ $tenant->public_id }}][features][]" value="{{ $outra }}">
                                    @endforeach
                                    <input type="checkbox" class="h-4 w-4 rounded accent-brand-600" name="tenants[{{ $tenant->public_id }}][module]" value="1" @checked($state['module']) @disabled($locked) aria-label="{{ $tenant->name }}: módulo {{ $module->name }}">
                                </td>
                                @foreach ($available as $slug => $feature)
                                    <td class="text-center"><input type="checkbox" class="h-4 w-4 rounded accent-brand-600" name="tenants[{{ $tenant->public_id }}][features][]" value="{{ $slug }}" @checked(in_array($slug, $state['features'], true)) aria-label="{{ $tenant->name }}: {{ $feature['name'] }}"></td>
                                @endforeach
                            </tr>
                        @empty
                            <tr><td colspan="{{ 2 + count($available) }}" class="text-center text-stone-500">Nenhum cliente cadastrado.</td></tr>
                        @endforelse
                    </tbody>
                </x-platform.table>
                @if ($tenants->hasPages() || $tenants->isNotEmpty())
                    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-stone-100 px-5 py-4">
                        <div>{{ $tenants->links('pagination::simple-tailwind') }}</div>
                        @if ($tenants->isNotEmpty())
                            <x-platform.button icon="check-circle">Conferir mudanças</x-platform.button>
                        @endif
                    </div>
                @endif
            </form>
        </x-platform.panel>
    </div>
</x-layouts.platform>
