<x-layouts.platform title="Clientes" subtitle="Clínicas que usam o MedSales: endereço, situação e cadastro.">
    <x-slot:actions><x-platform.button :href="route('platform.tenants.create')" icon="plus">Novo cliente</x-platform.button></x-slot:actions>

    <x-platform.panel flush>
        <form method="GET" class="flex flex-wrap items-center gap-2 border-b border-stone-100 px-5 py-4">
            <label class="relative min-w-0 flex-1 sm:max-w-sm">
                <span class="sr-only">Buscar cliente</span>
                <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-stone-400" />
                <input type="search" name="busca" value="{{ $search }}" aria-label="Buscar cliente" placeholder="Nome ou subdomínio" class="w-full rounded-lg border border-stone-300 bg-white py-2 pl-9 pr-3 text-sm shadow-sm placeholder:text-stone-400 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600/20">
            </label>
            <x-platform.button variant="secondary">Buscar</x-platform.button>
            @if ($search !== '')
                <x-platform.button variant="ghost" :href="route('platform.tenants.index')">Limpar</x-platform.button>
            @endif
        </form>

        @if ($tenants->isEmpty())
            <x-platform.empty icon="search">{{ $search !== '' ? 'Nenhum cliente encontrado para "'.$search.'".' : 'Nenhum cliente encontrado.' }}</x-platform.empty>
        @else
            <x-platform.table>
                <thead><tr><th>Cliente</th><th class="hidden sm:table-cell">Endereço</th><th>Status</th><th class="hidden md:table-cell">Cadastro</th><th><span class="sr-only">Abrir</span></th></tr></thead>
                <tbody>
                    @foreach ($tenants as $tenant)
                        <tr class="group relative">
                            <td>
                                <span class="flex items-center gap-3">
                                    <x-tenant-logo :tenant="$tenant" size="h-9 w-9" />
                                    {{-- O link cobre a linha inteira. --}}
                                    <a class="font-medium text-stone-900 after:absolute after:inset-0 group-hover:text-brand-700" href="{{ route('platform.tenants.show', $tenant) }}">{{ $tenant->name }}<span class="block text-xs font-normal text-stone-500 sm:hidden">{{ $tenant->subdomain }}.{{ config('tenancy.base_domain') }}</span></a>
                                </span>
                            </td>
                            <td class="hidden text-stone-600 sm:table-cell">{{ $tenant->subdomain }}.{{ config('tenancy.base_domain') }}</td>
                            <td><x-platform.tenant-status :status="$tenant->status" /></td>
                            <td class="hidden whitespace-nowrap text-stone-600 md:table-cell">{{ \App\Shared\Support\LocalTime::format($tenant->created_at, 'd/m/Y') }}</td>
                            <td class="w-8 text-right"><x-icon name="chevron-right" class="inline h-4 w-4 text-stone-300 group-hover:text-stone-500" /></td>
                        </tr>
                    @endforeach
                </tbody>
            </x-platform.table>
        @endif
    </x-platform.panel>
    <div class="mt-4">{{ $tenants->links('pagination::simple-tailwind') }}</div>
</x-layouts.platform>
