<x-layouts.platform title="Visão geral" subtitle="Clientes, módulos e o que precisa de atenção na plataforma.">
    <x-slot:actions><x-platform.button :href="route('platform.tenants.create')" icon="plus">Novo cliente</x-platform.button></x-slot:actions>

    <dl class="mb-8 grid gap-4 sm:grid-cols-3">
        <x-platform.stat label="Clientes ativos" :value="$active" icon="building" />
        <x-platform.stat label="Clientes suspensos" :value="$suspended" icon="power" :tone="$suspended > 0 ? 'amber' : 'sky'" />
        <x-platform.stat label="Módulos em uso" :value="$modulesInUse" :suffix="'de '.$modulesTotal" icon="grid" tone="sky" />
    </dl>

    <div class="grid gap-6 xl:grid-cols-3">
        <x-platform.panel title="Clientes" description="Os mais recentes. Clique para abrir." flush class="xl:col-span-2">
            <x-slot:actions><x-platform.button variant="ghost" :href="route('platform.tenants.index')">Ver todos</x-platform.button></x-slot:actions>
            <ul class="divide-y divide-stone-100">
                @forelse ($recent as $tenant)
                    <li>
                        <a href="{{ route('platform.tenants.show', $tenant) }}" class="group flex items-center gap-3 px-5 py-3.5 transition hover:bg-stone-50/70">
                            <x-tenant-logo :tenant="$tenant" />
                            <span class="min-w-0 flex-1">
                                <span class="block truncate font-medium text-stone-900">{{ $tenant->name }}</span>
                                <span class="block truncate text-sm text-stone-500">{{ $tenant->subdomain }}.{{ config('tenancy.base_domain') }}</span>
                            </span>
                            <x-platform.tenant-status :status="$tenant->status" />
                            <x-icon name="chevron-right" class="h-4 w-4 text-stone-300 transition group-hover:translate-x-0.5 group-hover:text-stone-500" />
                        </a>
                    </li>
                @empty
                    <li><x-platform.empty icon="building">Nenhum cliente cadastrado.</x-platform.empty></li>
                @endforelse
            </ul>
        </x-platform.panel>

        <x-platform.panel title="Atalhos" flush>
            <ul class="divide-y divide-stone-100">
                @foreach ([
                    ['route' => 'platform.tenants.create', 'icon' => 'plus', 'title' => 'Novo cliente', 'text' => 'Subdomínio, módulos e convite do responsável.'],
                    ['route' => 'platform.tenants.index', 'icon' => 'building', 'title' => 'Clientes', 'text' => 'Identidade, módulos, pessoas e suspensão.'],
                    ['route' => 'platform.catalog.index', 'icon' => 'grid', 'title' => 'Módulos', 'text' => 'Funcionalidades e liberação por cliente.'],
                    ['route' => 'platform.audit', 'icon' => 'shield', 'title' => 'Auditoria', 'text' => 'O que foi feito na plataforma.'],
                ] as $atalho)
                    <li>
                        <a href="{{ route($atalho['route']) }}" class="group flex items-center gap-3 px-5 py-3.5 transition hover:bg-stone-50/70">
                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-brand-50 text-brand-700 transition group-hover:bg-brand-600 group-hover:text-white"><x-icon :name="$atalho['icon']" class="h-[18px] w-[18px]" /></span>
                            <span class="min-w-0 flex-1">
                                <span class="block text-sm font-medium text-stone-900">{{ $atalho['title'] }}</span>
                                <span class="block truncate text-xs text-stone-500">{{ $atalho['text'] }}</span>
                            </span>
                            <x-icon name="chevron-right" class="h-4 w-4 text-stone-300 transition group-hover:translate-x-0.5 group-hover:text-stone-500" />
                        </a>
                    </li>
                @endforeach
            </ul>
        </x-platform.panel>
    </div>
</x-layouts.platform>
