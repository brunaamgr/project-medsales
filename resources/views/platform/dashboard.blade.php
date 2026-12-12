<x-layouts.platform title="Visão geral" :subtitle="\App\Shared\Support\LocalTime::format(now(), 'd/m/Y').' · o que está esperando uma ação sua.'">
    {{-- PL02: "Foco de hoje" da prévia, só com o que o sistema já sabe. --}}
    <section class="mb-6 rounded-[14px] border border-linha bg-white px-[22px] py-5" aria-labelledby="foco">
        <h2 id="foco" class="text-[15px] font-semibold">Foco de hoje</h2>
        <p class="mb-3.5 text-[12.5px] text-suave">O que está esperando uma ação sua.</p>
        <div class="grid gap-3 md:grid-cols-3">
            @foreach ([
                ['num' => $pending, 'txt' => $pending === 1 ? 'convite esperando a pessoa aceitar' : 'convites esperando a pessoa aceitar', 'link' => route('platform.tenants.index'), 'botao' => 'Ver clientes'],
                ['num' => $suspended, 'txt' => $suspended === 1 ? 'cliente suspenso, sem acesso ao painel' : 'clientes suspensos, sem acesso ao painel', 'link' => route('platform.tenants.index', ['situacao' => 'suspensos']), 'botao' => 'Ver suspensos'],
                ['num' => $modulesInUse.' de '.$modulesTotal, 'txt' => 'módulos em uso por algum cliente', 'link' => route('platform.catalog.index'), 'botao' => 'Ver módulos'],
            ] as $item)
                <div class="flex flex-col gap-2.5 rounded-[10px] border border-linha bg-[#faf9f8] px-4 py-3.5">
                    <span class="text-2xl font-bold leading-none">{{ $item['num'] }}</span>
                    <span class="flex-1 text-[12.5px] text-suave">{{ $item['txt'] }}</span>
                    <x-platform.button variant="secondary" size="sm" :href="$item['link']" class="self-start">{{ $item['botao'] }}</x-platform.button>
                </div>
            @endforeach
        </div>
    </section>

    <dl class="mb-7 grid grid-cols-2 gap-4 lg:grid-cols-4">
        <x-platform.stat label="Clientes ativos" :value="$active" icon="building" />
        <x-platform.stat label="Clientes suspensos" :value="$suspended" icon="power" />
        <x-platform.stat label="Módulos em uso" :value="$modulesInUse" :suffix="'de '.$modulesTotal" icon="grid" />
        <x-platform.stat label="Pessoas com acesso" :value="$members" icon="users" hint="Sem contar o suporte MedSales" />
    </dl>

    <div class="mb-3.5 flex items-center justify-between">
        <h2 class="text-[15px] font-semibold">Seus clientes</h2>
        <a href="{{ route('platform.tenants.index') }}" class="text-[12.5px] font-semibold text-terra hover:underline">Ver todos</a>
    </div>
    <x-platform.panel flush>
        @if ($recent->isEmpty())
            <x-platform.empty icon="building">Nenhum cliente cadastrado.</x-platform.empty>
        @else
            <ul>
                <li aria-hidden="true" class="hidden grid-cols-[1.3fr_1.3fr_120px_90px] gap-4 px-[22px] py-2.5 text-[11px] font-semibold uppercase tracking-[.8px] text-suave md:grid">
                    <span>Cliente</span><span>Endereço</span><span>Módulos</span><span>Situação</span>
                </li>
                @foreach ($recent as $tenant)
                    <li class="border-t border-linha first:border-t-0 md:first:border-t">
                        <a href="{{ route('platform.tenants.show', $tenant) }}" class="grid grid-cols-[1fr_auto] items-center gap-4 px-[22px] py-3 text-[13px] transition hover:bg-[#fbfaf9] md:grid-cols-[1.3fr_1.3fr_120px_90px]">
                            <span class="flex min-w-0 items-center gap-3">
                                <x-tenant-logo :tenant="$tenant" size="h-8 w-8" />
                                <b class="truncate font-semibold">{{ $tenant->name }}</b>
                            </span>
                            <span class="hidden truncate text-suave md:block">{{ $tenant->subdomain }}.{{ config('tenancy.base_domain') }}</span>
                            <span class="hidden md:block"><span class="rounded-full bg-terra-bg px-2.5 py-1 text-xs font-bold text-terra-esc">{{ $resumo[$tenant->public_id]['modules'] }} {{ $resumo[$tenant->public_id]['modules'] === 1 ? 'módulo' : 'módulos' }}</span></span>
                            <span><x-platform.tenant-status :status="$tenant->status" /></span>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-platform.panel>
</x-layouts.platform>
