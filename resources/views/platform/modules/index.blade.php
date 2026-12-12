<x-layouts.platform title="Módulos" subtitle="Tudo o que já foi criado e pode ser liberado para os clientes.">
    {{-- PL02: cartões da prévia, com as funcionalidades de cada módulo. --}}
    <ul class="grid gap-4 [grid-template-columns:repeat(auto-fill,minmax(260px,1fr))]">
        @foreach ($modules as $slug => $module)
            @php($ready = count(array_filter($module->features, fn ($f) => $f['available'])))
            @php($total = count($module->features))
            @php($nomes = collect($module->features)->pluck('name')->map(fn (string $n): string => \Illuminate\Support\Str::before($n, ' · '))->unique()->values())
            <li>
                <a href="{{ route('platform.catalog.show', $slug) }}" class="group flex h-full flex-col rounded-[14px] border border-linha bg-white p-5 transition hover:border-[#d6d2cd]">
                    <span class="flex items-start justify-between gap-3">
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-[10px] bg-terra-bg text-terra"><x-icon name="layers" class="h-[18px] w-[18px]" /></span>
                        @if ($module->isAvailable())<x-platform.status tone="success">em uso</x-platform.status>@else<x-platform.status tone="warning">em breve</x-platform.status>@endif
                    </span>
                    <span class="mt-3.5 block text-base font-bold">{{ $module->name }}</span>
                    <span class="block text-[12.5px] text-suave">{{ $ready }} de {{ $total }} {{ $total === 1 ? 'funcionalidade pronta' : 'funcionalidades prontas' }}</span>
                    <ul class="mb-4 mt-3.5">
                        @foreach ($nomes->take(5) as $nome)
                            <li class="flex items-center gap-2.5 border-t border-[#f1efec] py-1.5 text-[13px] first:border-t-0"><span aria-hidden="true" class="h-[5px] w-[5px] shrink-0 rounded-full bg-terra"></span>{{ $nome }}</li>
                        @endforeach
                        @if ($nomes->count() > 5)
                            <li class="border-t border-[#f1efec] py-1.5 text-[12.5px] text-suave">e mais {{ $nomes->count() - 5 }}</li>
                        @endif
                    </ul>
                    <span class="mt-auto flex items-center justify-between border-t border-linha pt-3.5 text-xs font-medium text-suave">
                        <span>{{ $usage[$slug] }} {{ $usage[$slug] === 1 ? 'cliente' : 'clientes' }} · versão {{ $module->version }}</span>
                        <x-icon name="chevron-right" class="h-4 w-4 text-stone-300 transition group-hover:translate-x-0.5 group-hover:text-suave" />
                    </span>
                </a>
            </li>
        @endforeach
    </ul>
</x-layouts.platform>
