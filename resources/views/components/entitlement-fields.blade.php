@props(['modules', 'enabledModules' => [], 'enabledFeatures' => []])
{{-- Módulos e funcionalidades de um cliente (plataforma). PL02: um cartão por módulo, com chave liga/desliga
     e a lista de funcionalidades. Tudo continua sendo formulário: só vale ao salvar.
     OP11: módulo com grupos (linhas da Operação, ADR 0018) mostra cada grupo com contador e "marcar todos". --}}
<div class="grid gap-3.5 lg:grid-cols-2">
    @foreach ($modules as $slug => $module)
        @php($core = $slug === \App\Core\Modules\ModuleRegistry::CORE)
        @php($on = $core || in_array($slug, $enabledModules, true))
        @php($locked = ! $core && ! $module->isAvailable() && ! $on)
        @php($semGrupo = array_filter($module->features, fn (array $f): bool => $f['group'] === null))
        @php($ligadas = array_keys(array_filter($module->groups, fn (array $g, string $grupo): bool => collect($module->features)->where('group', $grupo)->keys()->intersect($enabledFeatures)->isNotEmpty(), ARRAY_FILTER_USE_BOTH)))
        <fieldset data-modulo="{{ $module->name }}" @if ($core) data-nucleo @endif @class([
            'group/mod flex flex-col rounded-[14px] border border-linha bg-white p-[18px]',
            'lg:col-span-2' => $module->groups !== [],
        ])>
            <legend class="sr-only">{{ $module->name }}</legend>
            <div class="flex items-center gap-3">
                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-[10px] bg-[#f1efed] text-[#b5b1ac] transition group-has-[[data-chave]:checked]/mod:bg-terra-bg group-has-[[data-chave]:checked]/mod:text-terra group-data-nucleo/mod:bg-terra-bg group-data-nucleo/mod:text-terra"><x-icon name="layers" class="h-[18px] w-[18px]" /></span>
                <span class="min-w-0 flex-1">
                    <span @class(['block text-[15px] font-bold', 'text-stone-500' => $locked])>{{ $module->name }}{{ $module->isAvailable() ? '' : ' (em breve)' }}</span>
                    <span class="block text-xs text-suave">{{ $core ? 'Sempre ativo' : count($module->features).' '.(count($module->features) === 1 ? 'funcionalidade' : 'funcionalidades') }}</span>
                </span>
                @if ($core)
                    <x-platform.chave :label="$module->name.' (sempre ativo)'" checked disabled />
                @else
                    <x-platform.chave :label="'Módulo '.$module->name" name="modules[]" data-chave :value="$slug" :checked="$on" :disabled="$locked" />
                @endif
            </div>

            <div class="transition group-has-[[data-chave]:not(:checked)]/mod:opacity-45">
                @if ($semGrupo !== [])
                    <div @class(['mt-3.5 border-t border-[#f1efec]', 'sm:grid sm:grid-cols-2 sm:gap-x-4' => $module->groups !== []])>
                        @foreach ($semGrupo as $feature => $meta)
                            <x-entitlement-feature :module="$module" :feature="$feature" :meta="$meta" :enabled-features="$enabledFeatures" />
                        @endforeach
                    </div>
                @endif

                @if ($module->groups !== [])
                    @if (count($ligadas) > 1)
                        <p class="mt-3 rounded-[10px] bg-[#fdf1dc] px-3 py-2 text-sm text-amber-900">
                            Este cliente tem mais de uma linha ligada. Cada linha tem os próprios pacientes, cadastros e lançamentos.
                        </p>
                    @endif
                    <div class="mt-3 grid gap-3.5 lg:grid-cols-2">
                        @foreach ($module->groups as $grupo => $info)
                            @php($itens = array_filter($module->features, fn (array $f): bool => $f['group'] === $grupo))
                            <section x-data="grupo" x-on:change="contar" class="rounded-xl border border-linha bg-[#fcfbfa] p-4" aria-labelledby="grupo-{{ $slug }}-{{ $grupo }}">
                                <div class="mb-2 flex flex-wrap items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <h3 id="grupo-{{ $slug }}-{{ $grupo }}" class="text-sm font-bold">{{ $info['name'] }}</h3>
                                        @if ($info['description'] !== '')<p class="text-xs text-suave">{{ $info['description'] }}</p>@endif
                                        @php($base = collect($itens)->filter(fn (array $f): bool => $f['requires'] === null)->keys()->first())
                                        @if ($base !== null)<p class="text-xs text-suave">Os cards precisam de {{ \Illuminate\Support\Str::before($itens[$base]['name'], ' · ') }}.</p>@endif
                                        <p class="mt-1 text-xs font-semibold text-terra" x-text="resumo" aria-live="polite">{{ count(array_intersect(array_keys($itens), $enabledFeatures)) }} de {{ count($itens) }} liberados</p>
                                    </div>
                                    <div class="flex gap-1">
                                        <button type="button" x-on:click="marcar" class="rounded-lg border border-linha bg-white px-2 py-1 text-xs font-semibold text-terra hover:bg-terra-bg">Marcar todos</button>
                                        <button type="button" x-on:click="desmarcar" class="rounded-lg border border-linha bg-white px-2 py-1 text-xs font-semibold text-suave hover:bg-[#f3f1ef]">Desmarcar</button>
                                    </div>
                                </div>
                                <div class="sm:grid sm:grid-cols-2 sm:gap-x-4">
                                    @foreach ($itens as $feature => $meta)
                                        <x-entitlement-feature :module="$module" :feature="$feature" :meta="$meta" :enabled-features="$enabledFeatures" grouped />
                                    @endforeach
                                </div>
                            </section>
                        @endforeach
                    </div>
                @endif
            </div>
        </fieldset>
    @endforeach
</div>
<p class="mt-3 text-[12.5px] text-suave">A funcionalidade só vale com o módulo ligado e, quando indicado, com a funcionalidade que ela requer. "Em breve" ainda não pode ser liberado; quem já tem não perde.</p>
