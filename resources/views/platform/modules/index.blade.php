<x-layouts.platform title="Módulos" subtitle="O que pode ser liberado para os clientes e quantos já usam cada módulo.">
    <ul class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        @foreach ($modules as $slug => $module)
            @php($ready = count(array_filter($module->features, fn ($f) => $f['available'])))
            @php($total = count($module->features))
            <li>
                <a href="{{ route('platform.catalog.show', $slug) }}" class="group flex h-full flex-col rounded-2xl border border-stone-200/80 bg-white p-5 shadow-[0_1px_2px_rgba(16,24,40,.04)] transition hover:-translate-y-0.5 hover:border-brand-600/40 hover:shadow-md">
                    <span class="flex items-start justify-between gap-3">
                        <span class="flex items-center gap-3">
                            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-700 transition group-hover:bg-brand-600 group-hover:text-white"><x-icon name="layers" class="h-5 w-5" /></span>
                            <span class="font-semibold text-stone-900">{{ $module->name }}</span>
                        </span>
                        @if ($module->isAvailable())<x-platform.status tone="success">em uso</x-platform.status>@else<x-platform.status>em breve</x-platform.status>@endif
                    </span>
                    <span class="mt-4 block text-sm text-stone-600">{{ $ready }} de {{ $total }} {{ $total === 1 ? 'funcionalidade pronta' : 'funcionalidades prontas' }}</span>
                    <span class="mt-2 block h-1.5 overflow-hidden rounded-full bg-stone-100" aria-hidden="true">
                        <span @class([
                            'block h-full rounded-full bg-brand-600',
                            'w-0' => $ready === 0,
                            'w-1/4' => $total > 0 && $ready > 0 && $ready / $total <= .25,
                            'w-1/2' => $total > 0 && $ready / $total > .25 && $ready / $total <= .5,
                            'w-3/4' => $total > 0 && $ready / $total > .5 && $ready / $total < 1,
                            'w-full' => $total > 0 && $ready === $total,
                        ])></span>
                    </span>
                    <span class="mt-auto flex items-center justify-between pt-4 text-sm text-stone-500">
                        <span>{{ $usage[$slug] }} {{ $usage[$slug] === 1 ? 'cliente' : 'clientes' }} · versão {{ $module->version }}</span>
                        <x-icon name="chevron-right" class="h-4 w-4 text-stone-300 transition group-hover:translate-x-0.5 group-hover:text-stone-500" />
                    </span>
                </a>
            </li>
        @endforeach
    </ul>
</x-layouts.platform>
