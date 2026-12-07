@props(['modules', 'enabledModules' => [], 'enabledFeatures' => []])
{{-- Módulos e funcionalidades de um cliente (plataforma). PL01: cada módulo num cartão.
     OP11: módulo com grupos (linhas da Operação, ADR 0018) mostra cada grupo com contador e "marcar todos". --}}
<div class="grid gap-4 lg:grid-cols-2">
    @foreach ($modules as $slug => $module)
        @php($core = $slug === \App\Core\Modules\ModuleRegistry::CORE)
        @php($on = $core || in_array($slug, $enabledModules, true))
        @php($locked = ! $core && ! $module->isAvailable() && ! $on)
        @php($semGrupo = array_filter($module->features, fn (array $f): bool => $f['group'] === null))
        @php($ligadas = array_keys(array_filter($module->groups, fn (array $g, string $grupo): bool => collect($module->features)->where('group', $grupo)->keys()->intersect($enabledFeatures)->isNotEmpty(), ARRAY_FILTER_USE_BOTH)))
        <fieldset @class([
            'rounded-xl border p-4 transition',
            'lg:col-span-2' => $module->groups !== [],
            'border-brand-600/30 bg-brand-50/40' => $on,
            'border-stone-200 bg-white' => ! $on,
        ])>
            <legend class="px-1">
                <label class="flex items-center gap-2 font-medium text-stone-900">
                    @if ($core)
                        <input type="checkbox" checked disabled class="h-4 w-4 rounded accent-brand-600">
                        <span>{{ $module->name }} <span class="text-sm font-normal text-stone-500">(sempre ativo)</span></span>
                    @else
                        <input type="checkbox" name="modules[]" value="{{ $slug }}" @checked($on) @disabled($locked) class="h-4 w-4 rounded accent-brand-600">
                        <span @class(['text-stone-500' => $locked])>{{ $module->name }}{{ $module->isAvailable() ? '' : ' (em breve)' }}</span>
                    @endif
                </label>
            </legend>

            @if ($semGrupo !== [])
                <div class="mt-1 grid grid-cols-2 gap-x-3 gap-y-2 text-sm">
                    @foreach ($semGrupo as $feature => $meta)
                        <x-entitlement-feature :module="$module" :feature="$feature" :meta="$meta" :enabled-features="$enabledFeatures" />
                    @endforeach
                </div>
            @endif

            @if ($module->groups !== [])
                @if (count($ligadas) > 1)
                    <p class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900 ring-1 ring-inset ring-amber-600/20">
                        Este cliente tem mais de uma linha ligada. Cada linha tem os próprios pacientes, cadastros e lançamentos.
                    </p>
                @endif
                <div class="mt-2 grid gap-4 lg:grid-cols-2">
                    @foreach ($module->groups as $grupo => $info)
                        @php($itens = array_filter($module->features, fn (array $f): bool => $f['group'] === $grupo))
                        <section x-data="grupo" x-on:change="contar" class="rounded-lg border border-stone-200 bg-white p-4" aria-labelledby="grupo-{{ $slug }}-{{ $grupo }}">
                            <div class="mb-3 flex flex-wrap items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <h3 id="grupo-{{ $slug }}-{{ $grupo }}" class="text-sm font-semibold text-stone-900">{{ $info['name'] }}</h3>
                                    @if ($info['description'] !== '')<p class="text-xs text-stone-500">{{ $info['description'] }}</p>@endif
                                    @php($base = collect($itens)->filter(fn (array $f): bool => $f['requires'] === null)->keys()->first())
                                    @if ($base !== null)<p class="text-xs text-stone-500">Os cards precisam de {{ \Illuminate\Support\Str::before($itens[$base]['name'], ' · ') }}.</p>@endif
                                    <p class="mt-1 text-xs font-medium text-brand-700" x-text="resumo" aria-live="polite">{{ count(array_intersect(array_keys($itens), $enabledFeatures)) }} de {{ count($itens) }} liberados</p>
                                </div>
                                <div class="flex gap-1">
                                    <button type="button" x-on:click="marcar" class="rounded-md px-2 py-1 text-xs font-medium text-brand-700 ring-1 ring-inset ring-brand-600/30 hover:bg-brand-50">Marcar todos</button>
                                    <button type="button" x-on:click="desmarcar" class="rounded-md px-2 py-1 text-xs font-medium text-stone-600 ring-1 ring-inset ring-stone-300 hover:bg-stone-50">Desmarcar</button>
                                </div>
                            </div>
                            <div class="grid gap-x-3 gap-y-2 text-sm sm:grid-cols-2">
                                @foreach ($itens as $feature => $meta)
                                    <x-entitlement-feature :module="$module" :feature="$feature" :meta="$meta" :enabled-features="$enabledFeatures" grouped />
                                @endforeach
                            </div>
                        </section>
                    @endforeach
                </div>
            @endif
        </fieldset>
    @endforeach
</div>
<p class="mt-3 text-sm text-stone-500">A funcionalidade só vale com o módulo marcado e, quando indicado, com a funcionalidade que ela requer. "Em breve" ainda não pode ser liberado; quem já tem não perde.</p>
