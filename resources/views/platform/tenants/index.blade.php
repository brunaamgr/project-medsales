<x-layouts.platform title="Clientes" :subtitle="$counts['todos'].' '.($counts['todos'] === 1 ? 'clínica usa' : 'clínicas usam').' o MedSales: endereço, situação e módulos.'">
    {{-- PL02: filtros por situação, busca, e lista ou cartões (a escolha fica guardada neste navegador). --}}
    <div x-data="vistaClientes" class="contents">
        <div class="mb-[18px] flex flex-wrap items-center gap-2">
            <nav aria-label="Situação" class="flex flex-wrap gap-1.5">
                @foreach (['todos' => 'Todos', 'ativos' => 'Ativos', 'suspensos' => 'Suspensos'] as $chave => $rotulo)
                    <a href="{{ route('platform.tenants.index', array_filter(['situacao' => $chave === 'todos' ? null : $chave, 'busca' => $search ?: null])) }}" @if ($situacao === $chave) aria-current="page" @endif
                        @class([
                            'rounded-lg border px-3.5 py-1.5 text-[13px] font-medium transition',
                            'border-linha bg-white text-tinta' => $situacao === $chave,
                            'border-transparent text-suave hover:text-tinta' => $situacao !== $chave,
                        ])>{{ $rotulo }} <span class="opacity-50">{{ $counts[$chave] }}</span></a>
                @endforeach
            </nav>
            <form method="GET" class="ml-auto flex w-full items-center gap-2 rounded-[10px] border border-linha bg-white px-3 text-suave sm:w-auto">
                @if ($situacao !== 'todos')<input type="hidden" name="situacao" value="{{ $situacao }}">@endif
                <x-icon name="search" class="h-4 w-4 shrink-0" />
                <label for="busca" class="sr-only">Buscar cliente</label>
                <input id="busca" type="search" name="busca" value="{{ $search }}" aria-label="Buscar cliente" placeholder="Nome ou subdomínio" class="w-full border-0! bg-transparent py-2 text-[13px] text-tinta shadow-none! outline-none sm:w-44">
            </form>
            <div class="inline-flex gap-[3px] rounded-[9px] bg-[#efedea] p-[3px]" role="group" aria-label="Forma de ver">
                <button type="button" x-on:click="verLista" x-bind:aria-pressed="lista" x-bind:class="lista ? 'bg-white text-tinta shadow-sm' : 'text-suave'" class="grid h-8 w-9 place-items-center rounded-[7px]" title="Ver em lista"><x-icon name="list" class="h-4 w-4" /><span class="sr-only">Lista</span></button>
                <button type="button" x-on:click="verCartoes" x-bind:aria-pressed="cartoes" x-bind:class="cartoes ? 'bg-white text-tinta shadow-sm' : 'text-suave'" class="grid h-8 w-9 place-items-center rounded-[7px]" title="Ver em cartões"><x-icon name="grid" class="h-4 w-4" /><span class="sr-only">Cartões</span></button>
            </div>
        </div>

        @if ($tenants->isEmpty())
            <x-platform.panel flush>
                <x-platform.empty icon="search">{{ $search !== '' ? 'Nenhum cliente encontrado para "'.$search.'".' : 'Nenhum cliente encontrado.' }}</x-platform.empty>
            </x-platform.panel>
        @else
            <div x-show="lista">
                <x-platform.panel flush>
                    <x-platform.table>
                        <thead><tr><th>Cliente</th><th>Situação</th><th class="hidden md:table-cell">Módulos</th><th class="hidden lg:table-cell">Pessoas</th><th class="hidden sm:table-cell">Endereço</th><th class="hidden xl:table-cell">Cadastro</th><th><span class="sr-only">Abrir</span></th></tr></thead>
                        <tbody>
                            @foreach ($tenants as $tenant)
                                @php($r = $resumo[$tenant->public_id])
                                <tr class="group relative">
                                    <td>
                                        <span class="flex items-center gap-3">
                                            <x-tenant-logo :tenant="$tenant" size="h-9 w-9" />
                                            {{-- O link cobre a linha inteira. --}}
                                            <a class="font-semibold after:absolute after:inset-0 group-hover:text-terra" href="{{ route('platform.tenants.show', $tenant) }}">{{ $tenant->name }}<span class="block text-xs font-medium text-suave sm:hidden">{{ $tenant->subdomain }}.{{ config('tenancy.base_domain') }}</span></a>
                                        </span>
                                    </td>
                                    <td><x-platform.tenant-status :status="$tenant->status" /></td>
                                    <td class="hidden md:table-cell">
                                        <span class="flex flex-col gap-1 text-[12.5px] text-suave"><span><b class="font-semibold text-tinta">{{ $r['modules'] }}</b> de {{ $modulesTotal }}</span>
                                            <svg aria-hidden="true" width="72" height="4" class="rounded"><rect width="72" height="4" rx="2" fill="#efedea"/><rect width="{{ $modulesTotal > 0 ? round(72 * $r['modules'] / $modulesTotal) : 0 }}" height="4" rx="2" fill="#1c1f24" fill-opacity=".55"/></svg>
                                        </span>
                                    </td>
                                    <td class="hidden text-suave lg:table-cell">{{ $r['members'] }}@if ($r['pending'] > 0) <x-platform.status tone="warning" class="ml-1">{{ $r['pending'] }} {{ $r['pending'] === 1 ? 'convite' : 'convites' }}</x-platform.status>@endif</td>
                                    <td class="hidden text-suave sm:table-cell">{{ $tenant->subdomain }}.{{ config('tenancy.base_domain') }}</td>
                                    <td class="hidden whitespace-nowrap text-suave xl:table-cell">{{ \App\Shared\Support\LocalTime::format($tenant->created_at, 'd/m/Y') }}</td>
                                    <td class="w-8 text-right"><x-icon name="chevron-right" class="inline h-4 w-4 text-stone-300 group-hover:text-suave" /></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </x-platform.table>
                </x-platform.panel>
            </div>

            <ul x-show="cartoes" x-cloak class="grid gap-4 [grid-template-columns:repeat(auto-fill,minmax(250px,1fr))]">
                @foreach ($tenants as $tenant)
                    @php($r = $resumo[$tenant->public_id])
                    <li>
                        <a href="{{ route('platform.tenants.show', $tenant) }}" class="block overflow-hidden rounded-[14px] border border-linha bg-white transition hover:border-[#d6d2cd]">
                            <x-platform.capa :tenant="$tenant" class="h-11">
                                <x-platform.tenant-status :status="$tenant->status" class="absolute right-3 top-3" />
                            </x-platform.capa>
                            <span class="relative -mt-5 block px-[18px] pb-4">
                                <x-tenant-logo :tenant="$tenant" size="h-12 w-12" class="border-[3px] border-white" />
                                <span class="mt-2 block text-[15px] font-bold">{{ $tenant->name }}</span>
                                <span class="block truncate text-xs text-suave">{{ $tenant->subdomain }}.{{ config('tenancy.base_domain') }}</span>
                                <span class="mt-3 flex items-center justify-between border-t border-linha pt-3 text-xs text-suave">
                                    <span><b class="font-semibold text-tinta">{{ $r['modules'] }}</b> de {{ $modulesTotal }} módulos</span>
                                    <span>{{ $r['members'] }} {{ $r['members'] === 1 ? 'pessoa' : 'pessoas' }}</span>
                                </span>
                            </span>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
        <div class="mt-4">{{ $tenants->links('pagination::simple-tailwind') }}</div>
    </div>
</x-layouts.platform>
