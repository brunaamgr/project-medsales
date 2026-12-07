@props(['title', 'parent' => null])
{{--
    Painel do cliente (PC01): menu lateral claro com ícones e grupos, barra do topo com o caminho da página
    e a conta. Mesmas fontes e acabamento da Operação copiada, na cor de cada cliente.
    $parent = [rótulo, url] quando a página fica dentro de outra (ex.: Equipe › Novo funcionário).
--}}
@php
    $brand = \App\Core\Tenancy\Branding::of($tenant);
    $user = auth()->user();
    $initials = collect(preg_split('/\s+/', trim((string) $user->name)) ?: [])
        ->filter()->take(2)->map(fn (string $p): string => mb_strtoupper(mb_substr($p, 0, 1)))->implode('');
    $isHome = request()->routeIs('dashboard');
    $admin = $user->can('core.usuario.view') || $user->can('core.branding.manage') || $user->can('core.audit.view');
@endphp
<x-layouts.base :title="$title" class="font-painel bg-[#faf9f7]">
    <x-slot:head>
        <link rel="stylesheet" href="/legado-operacao/shared/fonts.css">
    </x-slot:head>

    <a href="#conteudo" class="sr-only focus:not-sr-only focus:absolute focus:z-50 focus:m-2 focus:rounded-md focus:bg-white focus:p-2">Pular para o conteúdo</a>

    <div x-data="toggle" x-on:keydown.escape.window="close" class="md:flex">
        {{-- Fundo escuro atrás do menu aberto no celular. --}}
        <div x-cloak x-show="open" x-on:click="close" class="fixed inset-0 z-30 bg-stone-900/30 md:hidden" aria-hidden="true"></div>

        <nav id="menu" aria-label="Principal"
             x-bind:class="open ? 'translate-x-0' : '-translate-x-full'"
             class="fixed inset-y-0 left-0 z-40 flex w-72 -translate-x-full flex-col border-r border-stone-200 bg-white transition-transform md:sticky md:top-0 md:h-screen md:w-64 md:shrink-0 md:translate-x-0">
            <div class="flex items-center gap-3 px-5 pb-5 pt-6">
                <a href="{{ route('dashboard') }}" class="flex min-w-0 items-center gap-3" title="Início">
                    <x-tenant-logo :tenant="$tenant" size="h-10 w-10" class="ring-1 ring-stone-200" />
                    <span class="min-w-0">
                        <span class="block truncate font-titulo text-xl font-semibold leading-tight text-brand-700">{{ $brand->shortName }}</span>
                        <span class="block truncate text-[10.5px] uppercase tracking-[.16em] text-stone-400">Painel da clínica</span>
                    </span>
                </a>
                <button type="button" x-on:click="close" class="ml-auto rounded-md p-1.5 text-stone-500 hover:bg-stone-100 md:hidden" aria-label="Fechar menu">
                    <x-icon name="x" class="h-5 w-5" />
                </button>
            </div>

            <div class="flex-1 space-y-6 overflow-y-auto px-3 pb-4">
                <div class="space-y-0.5">
                    <x-painel-link :href="route('dashboard')" :active="$isHome" icon="home">Início</x-painel-link>
                </div>

                @if ($menu !== [])
                    <div>
                        <p class="px-3 pb-2 text-[10.5px] font-medium uppercase tracking-[.16em] text-stone-400">Módulos</p>
                        <div class="space-y-0.5">
                            @foreach ($menu as $module)
                                {{-- Cada módulo pode montar os próprios itens (ex.: Operação com Acompanhamento e Pré-anamnese). --}}
                                @if (view()->exists($module->slug.'::menu'))
                                    @include($module->slug.'::menu')
                                @else
                                    <x-painel-link :href="route($module->slug.'.home')" :active="request()->routeIs($module->slug.'.*')" icon="grid">{{ $module->name }}</x-painel-link>
                                @endif
                            @endforeach
                        </div>
                    </div>
                @endif

                @if ($admin)
                    <div>
                        <p class="px-3 pb-2 text-[10.5px] font-medium uppercase tracking-[.16em] text-stone-400">Administração</p>
                        <div class="space-y-0.5">
                            @can('core.usuario.view')
                                <x-painel-link :href="route('employees.index')" :active="request()->routeIs('employees.*', 'profiles.*')" icon="users">Equipe</x-painel-link>
                            @endcan
                            @can('core.branding.manage')
                                <x-painel-link :href="route('branding.edit')" :active="request()->routeIs('branding.*')" icon="palette">Identidade visual</x-painel-link>
                            @endcan
                            @can('core.audit.view')
                                <x-painel-link :href="route('audit.index')" :active="request()->routeIs('audit.*')" icon="shield">Auditoria</x-painel-link>
                            @endcan
                        </div>
                    </div>
                @endif
            </div>

            <div class="border-t border-stone-200 p-3">
                <div class="flex items-center gap-3 px-2 py-2">
                    <span aria-hidden="true" class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-brand-700 to-brand-600 text-xs font-semibold text-white">{{ $initials }}</span>
                    <span class="min-w-0">
                        <span class="block truncate text-sm font-medium text-stone-800">{{ $user->name }}</span>
                        @if ($user->email)
                            <span class="block truncate text-xs text-stone-500">{{ $user->email }}</span>
                        @endif
                    </span>
                </div>
                <x-painel-link :href="route('own-password.edit')" :active="request()->routeIs('own-password.*')" icon="key">Minha senha</x-painel-link>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-left text-[13.5px] text-stone-600 transition hover:bg-stone-100 hover:text-stone-900">
                        <x-icon name="logout" class="h-[18px] w-[18px] text-stone-400" />Sair
                    </button>
                </form>
            </div>
        </nav>

        <div class="min-w-0 flex-1">
            <header class="sticky top-0 z-20 flex h-16 items-center gap-3 border-b border-stone-200 bg-white/90 px-4 backdrop-blur md:px-8">
                <button type="button" x-on:click="toggle" x-bind:aria-expanded="open" aria-controls="menu" class="-ml-1 rounded-md p-2 text-stone-600 hover:bg-stone-100 md:hidden" aria-label="Abrir menu">
                    <x-icon name="menu" class="h-5 w-5" />
                </button>
                <nav aria-label="Caminho" class="min-w-0 text-sm">
                    <ol class="flex items-center gap-1.5 text-stone-500">
                        @if ($isHome)
                            <li class="font-medium text-stone-800">Início</li>
                        @else
                            <li><a href="{{ route('dashboard') }}" class="hover:text-brand-700">Início</a></li>
                            @if ($parent)
                                <li aria-hidden="true"><x-icon name="chevron-right" class="h-3.5 w-3.5 text-stone-300" /></li>
                                <li><a href="{{ $parent[1] }}" class="hover:text-brand-700">{{ $parent[0] }}</a></li>
                            @endif
                            <li aria-hidden="true"><x-icon name="chevron-right" class="h-3.5 w-3.5 text-stone-300" /></li>
                            <li class="truncate font-medium text-stone-800" aria-current="page">{{ $title }}</li>
                        @endif
                    </ol>
                </nav>
                <span class="ml-auto hidden truncate text-sm text-stone-500 sm:block">{{ $tenant->name }}</span>
            </header>

            <main id="conteudo" class="mx-auto max-w-7xl p-4 md:p-8">
                <div class="mb-6">
                    @isset($heading)
                        {{ $heading }}
                    @else
                        <h1 class="font-titulo text-3xl font-semibold text-stone-900">{{ $title }}</h1>
                    @endisset
                </div>
                {{ $slot }}
            </main>
        </div>
    </div>
</x-layouts.base>
