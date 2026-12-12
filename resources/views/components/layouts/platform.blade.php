@props(['title', 'subtitle' => null, 'breadcrumbs' => [], 'theme' => null, 'header' => true])
{{-- Plataforma (PL02): visual da prévia "Medsales Admin". Menu lateral branco que recolhe, barra de busca no topo,
     título com caminho e ações. "header=false" deixa a página montar o próprio topo (ficha do cliente e do módulo). --}}
@php($pessoa = auth()->user())
@php($iniciais = collect(preg_split('/\s+/', trim((string) $pessoa?->name)) ?: [])->filter()->take(2)->map(fn (string $p): string => mb_strtoupper(mb_substr($p, 0, 1)))->join(''))
@php($totalClientes = \App\Core\Tenancy\Models\Tenant::query()->count())
@php($totalModulos = count(app(\App\Core\Modules\ModuleRegistry::class)->business()))
<x-layouts.base :title="$title" :theme="$theme" class="plataforma bg-fundo! font-admin text-tinta">
    <a href="#conteudo" class="sr-only focus:not-sr-only focus:absolute focus:z-50 focus:m-2 focus:rounded-md focus:bg-white focus:p-2">Pular para o conteúdo</a>

    <div x-data="menuPlataforma" x-bind:class="recolhido ? 'recolhido' : ''" class="md:flex">
        {{-- Topo no celular --}}
        <header class="sticky top-0 z-30 flex items-center justify-between border-b border-linha bg-white px-4 py-3 md:hidden">
            <a href="{{ route('platform.dashboard') }}" class="flex items-center gap-2.5">
                <span aria-hidden="true" class="flex h-8 w-8 items-center justify-center rounded-lg bg-terra text-xs font-extrabold text-white">MS</span>
                <span class="text-sm font-bold">Medsales <span class="font-medium text-suave">Painel administrativo</span></span>
            </a>
            <button type="button" x-on:click="abrir" x-bind:aria-expanded="aberto" aria-controls="menu" aria-label="Menu" class="rounded-lg p-2 text-suave hover:bg-[#f3f1ef] hover:text-tinta">
                <x-icon name="menu" class="h-5 w-5" />
            </button>
        </header>

        <nav id="menu" aria-label="Principal" x-bind:class="aberto ? 'flex!' : ''" class="menu-lateral hidden flex-col gap-0.5 border-r border-linha bg-white px-3.5 pb-4 md:sticky md:top-0 md:flex md:h-screen md:w-60 md:shrink-0">
            <a href="{{ route('platform.dashboard') }}" class="marca hidden items-center gap-3 px-1 pb-4 pt-5 md:flex">
                <span aria-hidden="true" class="flex h-[34px] w-[34px] shrink-0 items-center justify-center rounded-[10px] bg-terra text-xs font-extrabold text-white">MS</span>
                <span class="so-aberto leading-tight">
                    <span class="block text-sm font-bold">Medsales</span>
                    <span class="block text-[11.5px] text-suave">Painel administrativo</span>
                </span>
            </a>

            <p class="so-aberto mx-3 mb-1.5 mt-3.5 text-[10.5px] font-bold uppercase tracking-[1.2px] text-[#a3a7b0]">Geral</p>
            <x-platform.nav-item :href="route('platform.dashboard')" icon="home" :active="request()->routeIs('platform.dashboard')">Visão geral</x-platform.nav-item>
            <x-platform.nav-item :href="route('platform.tenants.index')" icon="users" :count="$totalClientes" :active="request()->routeIs('platform.tenants.*')">Clientes</x-platform.nav-item>

            <p class="so-aberto mx-3 mb-1.5 mt-3.5 text-[10.5px] font-bold uppercase tracking-[1.2px] text-[#a3a7b0]">Produto</p>
            <x-platform.nav-item :href="route('platform.catalog.index')" icon="grid" :count="$totalModulos" :active="request()->routeIs('platform.catalog.*')">Módulos</x-platform.nav-item>
            @foreach (app(\App\Core\Modules\ModuleRegistry::class)->business() as $platformModule)
                @foreach ($platformModule->platformMenu as $menuRoute => $menuLabel)
                    <x-platform.nav-item :href="route($menuRoute)" icon="layers" :active="request()->routeIs(Str::beforeLast($menuRoute, '.').'.*')">{{ $menuLabel }}</x-platform.nav-item>
                @endforeach
            @endforeach

            <p class="so-aberto mx-3 mb-1.5 mt-3.5 text-[10.5px] font-bold uppercase tracking-[1.2px] text-[#a3a7b0]">Segurança</p>
            <x-platform.nav-item :href="route('platform.audit')" icon="shield" :active="request()->routeIs('platform.audit')">Auditoria</x-platform.nav-item>

            <form method="POST" action="{{ route('logout') }}" class="eu mt-6 flex items-center gap-2.5 border-t border-linha px-1.5 pb-1 pt-3.5 md:mt-auto">
                @csrf
                <span aria-hidden="true" class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-terra-cl text-xs font-bold text-white">{{ $iniciais ?: '?' }}</span>
                <span class="so-aberto min-w-0 flex-1 leading-tight">
                    <span class="block truncate text-[13px] font-bold">{{ $pessoa?->name }}</span>
                    <span class="block truncate text-[11.5px] text-suave">Administração</span>
                </span>
                <button class="rounded-lg p-2 text-suave transition hover:bg-[#f3f1ef] hover:text-tinta" title="Sair">
                    <x-icon name="logout" class="h-[18px] w-[18px]" /><span class="sr-only">Sair</span>
                </button>
            </form>
            <button type="button" x-on:click="alternar" class="recolher nav-item hidden h-10 items-center gap-3 rounded-lg px-3 text-[13.5px] font-medium text-suave transition hover:bg-[#f6f5f3] hover:text-tinta md:flex" x-bind:title="recolhido ? 'Abrir menu' : 'Recolher menu'">
                <x-icon name="chevron-right" class="seta h-[18px] w-[18px] shrink-0 rotate-180 transition" />
                <span class="so-aberto">Recolher menu</span>
            </button>
        </nav>

        <main id="conteudo" class="min-w-0 flex-1">
            <div class="mx-auto max-w-[1400px] px-4 pb-16 pt-5 md:px-8">
                {{-- Barra do topo: busca de clientes e novo cliente --}}
                <div class="mb-6 flex items-center gap-3">
                    <form method="GET" action="{{ route('platform.tenants.index') }}" role="search" class="flex max-w-[420px] flex-1 items-center gap-2.5 rounded-[10px] border border-linha bg-white px-3.5 text-suave focus-within:border-terra-cl focus-within:ring-3 focus-within:ring-terra-bg">
                        <x-icon name="search" class="h-[18px] w-[18px] shrink-0" />
                        <label class="sr-only" for="busca-topo">Buscar cliente</label>
                        <input id="busca-topo" type="search" name="busca" value="{{ request()->routeIs('platform.tenants.index') ? request('busca') : '' }}" placeholder="Buscar cliente por nome ou endereço" class="min-w-0 flex-1 border-0! bg-transparent py-2.5 text-[13.5px] text-tinta shadow-none! outline-none placeholder:text-suave">
                    </form>
                    <div class="ml-auto flex items-center gap-2.5">
                        <x-platform.button variant="terra" icon="plus" :href="route('platform.tenants.create')"><span class="hidden sm:inline">Novo cliente</span></x-platform.button>
                    </div>
                </div>

                @if ($header)
                    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
                        <div class="min-w-0">
                            @if ($breadcrumbs !== [])
                                <nav aria-label="Caminho" class="mb-1">
                                    <ol class="flex flex-wrap items-center gap-1 text-[13px] font-medium text-suave">
                                        @foreach ($breadcrumbs as $rotulo => $link)
                                            <li class="flex items-center gap-1">
                                                @if ($link)<a href="{{ $link }}" class="hover:text-terra">{{ $rotulo }}</a>@else<span>{{ $rotulo }}</span>@endif
                                                <x-icon name="chevron-right" class="h-3.5 w-3.5 text-stone-400" />
                                            </li>
                                        @endforeach
                                    </ol>
                                </nav>
                            @endif
                            <h1 class="text-[26px] font-bold leading-tight tracking-[-0.5px]">{{ $title }}</h1>
                            @if ($subtitle)<p class="mt-1 max-w-2xl text-[13px] font-medium text-suave">{{ $subtitle }}</p>@endif
                        </div>
                        @isset($actions)
                            <div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>
                        @endisset
                    </div>
                @endif

                @if (session('status'))
                    <div role="status" class="mb-6 flex items-start gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                        <x-icon name="check-circle" class="mt-px h-5 w-5 shrink-0 text-emerald-600" />
                        <span>{{ session('status') }}</span>
                    </div>
                @endif
                @if (session('invite_url'))
                    <x-alert class="mb-6">
                        Ambiente local: o e-mail vai só para o log. Link do convite:
                        <a class="block break-all underline" href="{{ session('invite_url') }}">{{ session('invite_url') }}</a>
                    </x-alert>
                @endif

                {{ $slot }}
            </div>
        </main>
    </div>
</x-layouts.base>
