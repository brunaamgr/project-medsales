<x-layouts.platform :title="$module->name" :header="false">
    {{-- PL02: página do módulo no visual da prévia: capa com números, funcionalidades em cartões e a matriz cliente × funcionalidade.
         A liberação continua passando pela conferência antes de gravar. --}}
    @php($prontas = count(array_filter($module->features, fn (array $f): bool => $f['available'])))
    @php($comModulo = collect($states)->filter(fn (array $s): bool => $s['module'])->count())
    <section class="mb-6 rounded-[14px] border border-linha bg-white px-[26px] pb-6 pt-5">
        <x-platform.button variant="secondary" size="sm" icon="chevron-right" :href="route('platform.catalog.index')" class="[&>svg]:rotate-180">Módulos</x-platform.button>
        <div class="mt-4 flex flex-wrap items-center gap-4">
            <span class="flex h-[52px] w-[52px] shrink-0 items-center justify-center rounded-[14px] bg-terra-bg text-terra"><x-icon name="layers" class="h-7 w-7" /></span>
            <div class="min-w-0 flex-1">
                <h1 class="text-2xl font-bold leading-tight tracking-[-0.6px]">{{ $module->name }}</h1>
                <p class="text-[13.5px] text-suave">Versão {{ $module->version }}{{ $dependencies !== [] ? ' · depende de '.implode(', ', $dependencies) : '' }}</p>
            </div>
            <dl class="flex gap-2.5">
                <div class="min-w-24 rounded-[14px] border border-linha bg-[#faf9f8] px-4 py-2.5 text-center"><dd class="text-xl font-bold leading-tight">{{ $comModulo }}</dd><dt class="text-[11.5px] text-suave">{{ $comModulo === 1 ? 'cliente' : 'clientes' }}</dt></div>
                <div class="min-w-24 rounded-[14px] border border-linha bg-[#faf9f8] px-4 py-2.5 text-center"><dd class="text-xl font-bold leading-tight">{{ $prontas }}<span class="text-sm font-medium text-suave">/{{ count($module->features) }}</span></dd><dt class="text-[11.5px] text-suave">prontas</dt></div>
            </dl>
        </div>
        @if ($module->platformMenu !== [])
            <div class="mt-4 flex flex-wrap gap-2">
                @foreach ($module->platformMenu as $menuRoute => $menuLabel)
                    <x-platform.button variant="secondary" size="sm" icon="sliders" :href="route($menuRoute)">{{ $menuLabel }}</x-platform.button>
                @endforeach
            </div>
        @endif
    </section>

    @if ($errors->any())
        <x-alert tone="error" class="mb-4">{{ $errors->first() }}</x-alert>
    @endif

    @unless ($module->isAvailable())
        <x-alert class="mb-6">Módulo previsto, ainda sem telas. Não pode ser liberado a novos clientes; quem já tem continua com ele.</x-alert>
    @endunless

    @if ($module->groups !== [])
        {{-- OP11: uma linha por vez (ADR 0018). --}}
        <nav aria-label="Linhas do módulo" class="mb-5 flex flex-wrap gap-1.5">
            @foreach ($module->groups as $grupo => $info)
                <a href="{{ route('platform.catalog.show', [$module->slug, 'linha' => $grupo]) }}" @if ($grupo === $linha) aria-current="page" @endif
                    @class([
                        'rounded-lg border px-3.5 py-1.5 text-[13px] font-medium transition',
                        'border-linha bg-white text-tinta' => $grupo === $linha,
                        'border-transparent text-suave hover:text-tinta' => $grupo !== $linha,
                    ])>{{ $info['name'] }} <span class="opacity-50">{{ collect($module->features)->where('group', $grupo)->count() }}</span></a>
            @endforeach
        </nav>
        @if (($module->groups[$linha]['description'] ?? '') !== '')
            <p class="-mt-2 mb-5 text-sm text-suave">{{ $module->groups[$linha]['description'] }}</p>
        @endif
    @endif

    <div class="mb-3.5 flex flex-wrap items-baseline justify-between gap-2">
        <h2 class="text-[15px] font-semibold">Funcionalidades</h2>
        <span class="text-xs text-suave">Em cada cliente, o Super Adm decide quais perfis recebem essas permissões.</span>
    </div>
    <ul class="mb-8 grid gap-3.5 [grid-template-columns:repeat(auto-fill,minmax(240px,1fr))]">
        @foreach ($features as $slug => $feature)
            <li class="flex flex-col rounded-[14px] border border-linha bg-white px-[18px] py-4">
                <h3 class="text-sm font-bold">{{ $feature['name'] }}</h3>
                @if ($feature['requires'])<p class="text-xs text-suave">Requer {{ $module->features[$feature['requires']]['name'] }}</p>@endif
                @if ($feature['needs'] !== [])<p class="text-xs text-amber-800">Requer {{ implode(' e ', array_map(fn (string $f): string => app(\App\Core\Modules\ModuleRegistry::class)->featureLabel($f), $feature['needs'])) }}</p>@endif
                <p class="mt-2 flex flex-wrap gap-1"><x-feature-status :feature="$feature" /></p>
                <ul class="mt-3 space-y-1 border-t border-[#f1efec] pt-2.5 text-[12.5px] text-suave">
                    @forelse ($permissions[$slug] ?? [] as $permission)
                        <li>{{ $permission['description'] }}@if ($permission['super_only']) <x-platform.status tone="warning">só Super Adm</x-platform.status>@endif</li>
                    @empty
                        <li class="text-stone-400">Sem permissão própria.</li>
                    @endforelse
                </ul>
            </li>
        @endforeach
        @if (($permissions[''] ?? []) !== [])
            <li class="flex flex-col rounded-[14px] border border-dashed border-linha bg-white px-[18px] py-4">
                <h3 class="text-sm font-bold">Módulo inteiro</h3>
                <ul class="mt-3 space-y-1 border-t border-[#f1efec] pt-2.5 text-[12.5px] text-suave">@foreach ($permissions[''] as $permission)<li>{{ $permission['description'] }}</li>@endforeach</ul>
            </li>
        @endif
    </ul>

    <x-platform.panel title="Liberação por cliente" description="Clique num quadradinho para ligar ou tirar. A funcionalidade só vale com o módulo ligado; ligar só o módulo liga as funcionalidades padrão. Desligar não apaga dados. Nada grava antes de conferir." flush>
        <form method="POST" action="{{ route('platform.catalog.review', $module->slug) }}">
            @csrf
            <x-platform.table class="[&_td]:text-center [&_th]:text-center [&_th:first-child]:text-left [&_td:first-child]:text-left">
                <thead>
                    <tr><th>Cliente</th><th>Módulo</th>@foreach ($available as $feature)<th class="normal-case! tracking-normal!">{{ $linha === null ? $feature['name'] : \Illuminate\Support\Str::before($feature['name'], ' · ') }}</th>@endforeach</tr>
                </thead>
                <tbody>
                    @forelse ($tenants as $tenant)
                        @php($state = $states[$tenant->public_id])
                        @php($locked = ! $module->isAvailable() && ! $state['module'])
                        <tr>
                            <td>
                                <span class="flex items-center gap-2.5">
                                    <x-tenant-logo :tenant="$tenant" size="h-8 w-8" />
                                    <a class="font-semibold hover:text-terra hover:underline" href="{{ route('platform.tenants.show', $tenant) }}">{{ $tenant->name }}</a>
                                    @if ($tenant->status !== 'active') <x-platform.tenant-status :status="$tenant->status" /> @endif
                                </span>
                            </td>
                            <td>
                                <input type="hidden" name="tenants[{{ $tenant->public_id }}][module]" value="0">
                                @foreach (array_intersect($others, $state['features']) as $outra)
                                    <input type="hidden" name="tenants[{{ $tenant->public_id }}][features][]" value="{{ $outra }}">
                                @endforeach
                                <x-platform.chave :label="$tenant->name.': módulo '.$module->name" name="tenants[{{ $tenant->public_id }}][module]" value="1" :checked="$state['module']" :disabled="$locked" />
                            </td>
                            @foreach ($available as $slug => $feature)
                                <td>
                                    <label class="relative inline-grid h-[30px] w-[30px] cursor-pointer place-items-center">
                                        <input type="checkbox" class="peer absolute inset-0 m-0 h-full w-full cursor-pointer opacity-0" name="tenants[{{ $tenant->public_id }}][features][]" value="{{ $slug }}" @checked(in_array($slug, $state['features'], true)) aria-label="{{ $tenant->name }}: {{ $feature['name'] }}">
                                        <span aria-hidden="true" class="pointer-events-none grid h-[30px] w-[30px] place-items-center rounded-[10px] bg-[#f4f2f0] text-[#cfcbc6] transition peer-checked:bg-terra-bg peer-checked:text-terra peer-focus-visible:ring-3 peer-focus-visible:ring-terra-cl"><x-icon name="check-circle" class="h-4 w-4" /></span>
                                    </label>
                                </td>
                            @endforeach
                        </tr>
                    @empty
                        <tr><td colspan="{{ 2 + count($available) }}" class="text-center! text-suave">Nenhum cliente cadastrado.</td></tr>
                    @endforelse
                </tbody>
            </x-platform.table>
            @if ($tenants->hasPages() || $tenants->isNotEmpty())
                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-linha px-5 py-4">
                    <div>{{ $tenants->links('pagination::simple-tailwind') }}</div>
                    @if ($tenants->isNotEmpty())
                        <x-platform.button icon="check-circle">Conferir mudanças</x-platform.button>
                    @endif
                </div>
            @endif
        </form>
    </x-platform.panel>

    @php($semModulo = $tenants->filter(fn ($t): bool => ! $states[$t->public_id]['module']))
    @if ($semModulo->isNotEmpty())
        <h2 class="mb-3 mt-8 text-[15px] font-semibold">Ainda não têm</h2>
        <ul class="flex flex-wrap gap-2.5">
            @foreach ($semModulo as $tenant)
                <li><a href="{{ route('platform.tenants.show', $tenant) }}" class="flex items-center gap-2.5 rounded-2xl border border-linha bg-white py-2 pl-2 pr-3 text-[13px] font-semibold hover:border-[#d6d2cd]"><x-tenant-logo :tenant="$tenant" size="h-8 w-8" />{{ $tenant->name }}</a></li>
            @endforeach
        </ul>
    @endif
</x-layouts.platform>
