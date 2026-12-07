@props(['title', 'subtitle' => null, 'breadcrumbs' => [], 'theme' => null])
{{-- Plataforma (PL01): menu lateral escuro com ícones, cabeçalho com caminho, título, subtítulo e ações. --}}
@php($pessoa = auth()->user())
@php($iniciais = collect(preg_split('/\s+/', trim((string) $pessoa?->name)) ?: [])->filter()->take(2)->map(fn (string $p): string => mb_strtoupper(mb_substr($p, 0, 1)))->join(''))
<x-layouts.base :title="$title" :theme="$theme">
    <a href="#conteudo" class="sr-only focus:not-sr-only focus:absolute focus:z-50 focus:m-2 focus:rounded-md focus:bg-white focus:p-2">Pular para o conteúdo</a>

    <div x-data="toggle" class="md:flex">
        {{-- Topo no celular --}}
        <header class="sticky top-0 z-30 flex items-center justify-between border-b border-stone-800 bg-stone-950 px-4 py-3 text-white md:hidden">
            <a href="{{ route('platform.dashboard') }}" class="flex items-center gap-2.5">
                <span aria-hidden="true" class="flex h-8 w-8 items-center justify-center rounded-lg bg-brand-600 text-sm font-bold">M</span>
                <span class="text-sm font-semibold">MedSales <span class="font-normal text-stone-400">Plataforma</span></span>
            </a>
            <button type="button" x-on:click="toggle" x-bind:aria-expanded="open" aria-controls="menu" aria-label="Menu" class="rounded-lg p-2 text-stone-300 hover:bg-white/10 hover:text-white">
                <x-icon name="menu" class="h-5 w-5" />
            </button>
        </header>

        <nav id="menu" aria-label="Principal" x-bind:class="open ? 'flex!' : ''" class="hidden flex-col bg-stone-950 px-3 pb-4 text-sm md:sticky md:top-0 md:flex md:h-screen md:w-64 md:shrink-0">
            <a href="{{ route('platform.dashboard') }}" class="hidden items-center gap-3 px-3 pb-6 pt-6 md:flex">
                <span aria-hidden="true" class="flex h-9 w-9 items-center justify-center rounded-xl bg-brand-600 text-base font-bold text-white shadow-lg shadow-brand-900/40">M</span>
                <span class="leading-tight">
                    <span class="block text-[15px] font-semibold text-white">MedSales</span>
                    <span class="block text-xs text-stone-400">Plataforma</span>
                </span>
            </a>

            <p class="px-3 pb-2 pt-4 text-[11px] font-semibold uppercase tracking-wider text-stone-500 md:pt-0">Gestão</p>
            <div class="flex flex-col gap-0.5">
                <x-platform.nav-item :href="route('platform.dashboard')" icon="home" :active="request()->routeIs('platform.dashboard')">Visão geral</x-platform.nav-item>
                <x-platform.nav-item :href="route('platform.tenants.index')" icon="building" :active="request()->routeIs('platform.tenants.*') || request()->routeIs('platform.modules.*')">Clientes</x-platform.nav-item>
                <x-platform.nav-item :href="route('platform.catalog.index')" icon="grid" :active="request()->routeIs('platform.catalog.*')">Módulos</x-platform.nav-item>
                @foreach (app(\App\Core\Modules\ModuleRegistry::class)->business() as $platformModule)
                    @foreach ($platformModule->platformMenu as $menuRoute => $menuLabel)
                        <x-platform.nav-item :href="route($menuRoute)" icon="layers" :active="request()->routeIs(Str::beforeLast($menuRoute, '.').'.*')">{{ $menuLabel }}</x-platform.nav-item>
                    @endforeach
                @endforeach
            </div>

            <p class="px-3 pb-2 pt-6 text-[11px] font-semibold uppercase tracking-wider text-stone-500">Segurança</p>
            <div class="flex flex-col gap-0.5">
                <x-platform.nav-item :href="route('platform.audit')" icon="shield" :active="request()->routeIs('platform.audit')">Auditoria</x-platform.nav-item>
            </div>

            <form method="POST" action="{{ route('logout') }}" class="mt-6 flex items-center gap-3 rounded-xl border border-white/10 bg-white/5 p-3 md:mt-auto">
                @csrf
                <span aria-hidden="true" class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-stone-700 text-xs font-semibold text-white">{{ $iniciais ?: '?' }}</span>
                <span class="min-w-0 flex-1 leading-tight">
                    <span class="block truncate text-sm font-medium text-white">{{ $pessoa?->name }}</span>
                    <span class="block truncate text-xs text-stone-400">Administração</span>
                </span>
                <button class="rounded-lg p-2 text-stone-400 transition hover:bg-white/10 hover:text-white" title="Sair">
                    <x-icon name="logout" class="h-[18px] w-[18px]" /><span class="sr-only">Sair</span>
                </button>
            </form>
        </nav>

        <main id="conteudo" class="min-w-0 flex-1">
            <div class="mx-auto max-w-7xl px-4 py-6 md:px-8 md:py-8">
                <div class="mb-8 flex flex-wrap items-end justify-between gap-4">
                    <div class="min-w-0">
                        @if ($breadcrumbs !== [])
                            <nav aria-label="Caminho" class="mb-2">
                                <ol class="flex flex-wrap items-center gap-1 text-sm text-stone-500">
                                    @foreach ($breadcrumbs as $rotulo => $link)
                                        <li class="flex items-center gap-1">
                                            @if ($link)<a href="{{ $link }}" class="hover:text-brand-700">{{ $rotulo }}</a>@else<span>{{ $rotulo }}</span>@endif
                                            <x-icon name="chevron-right" class="h-3.5 w-3.5 text-stone-400" />
                                        </li>
                                    @endforeach
                                </ol>
                            </nav>
                        @endif
                        <h1 class="text-2xl font-semibold tracking-tight text-stone-900 md:text-[1.7rem]">{{ $title }}</h1>
                        @if ($subtitle)<p class="mt-1 max-w-2xl text-sm text-stone-500">{{ $subtitle }}</p>@endif
                    </div>
                    @isset($actions)
                        <div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>
                    @endisset
                </div>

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
