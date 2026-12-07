@php
    $access = app(\App\Core\Permissions\AccessResolver::class);
    $user = auth()->user();
    $modules = array_filter(app(\App\Core\Modules\ModuleRegistry::class)->business(), fn ($m) => $access->hasAnyIn($user, $m->slug));
    $hour = (int) now(config('app.display_timezone'))->format('G');
    $greeting = $hour < 12 ? 'Bom dia' : ($hour < 18 ? 'Boa tarde' : 'Boa noite');
@endphp
<x-layouts.app title="Início">
    <x-slot:heading>
        <section class="relative overflow-hidden rounded-2xl border border-stone-200 bg-white px-6 py-7 shadow-[0_1px_3px_rgba(0,0,0,.04)] md:px-8">
            <span aria-hidden="true" class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-brand-700 via-brand-600 to-brand-100"></span>
            <p class="text-xs font-medium uppercase tracking-[.16em] text-brand-600">{{ \Illuminate\Support\Str::ucfirst(now(config('app.display_timezone'))->translatedFormat('l, d \d\e F')) }}</p>
            <h1 class="mt-2 font-titulo text-4xl font-semibold text-stone-900">{{ $greeting }}, {{ \Illuminate\Support\Str::before($user->name, ' ') ?: $user->name }}</h1>        </section>
    </x-slot:heading>

    {{-- Cada módulo pode ter um resumo na tela inicial (ex.: consultas de hoje). --}}
    @foreach ($modules as $module)
        @includeIf($module->slug.'::dashboard.summary')
    @endforeach

    @feature('core.inicio_atalhos')
        @php
            $atalhos = '';
            foreach ($modules as $module) {
                if (view()->exists($module->slug.'::dashboard.atalhos')) {
                    $atalhos .= view($module->slug.'::dashboard.atalhos')->render();
                }
            }
        @endphp
        @if (trim($atalhos) !== '')
            <section aria-labelledby="atalhos-titulo" class="mb-8">
                <h2 id="atalhos-titulo" class="mb-3 text-xs font-medium uppercase tracking-[.16em] text-stone-500">Acesso rápido</h2>
                <ul class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">{!! $atalhos !!}</ul>
            </section>
        @endif

        <section aria-labelledby="areas-titulo">
            <h2 id="areas-titulo" class="mb-3 text-xs font-medium uppercase tracking-[.16em] text-stone-500">Áreas do sistema</h2>
            <ul class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($modules as $module)
                    @if (view()->exists($module->slug.'::dashboard.cards'))
                        @include($module->slug.'::dashboard.cards')
                    @else
                        <li><x-hub-card :href="route($module->slug.'.home')" :title="$module->name" text="Em construção." icon="grid" /></li>
                    @endif
                @endforeach
                @can('core.usuario.view')
                    <li><x-hub-card :href="route('employees.index')" title="Equipe" text="Pessoas, perfis de acesso e senhas." icon="users" /></li>
                @endcan
                @can('core.branding.manage')
                    <li><x-hub-card :href="route('branding.edit')" title="Identidade visual" text="Logo e cor do sistema." icon="palette" /></li>
                @endcan
                @can('core.audit.view')
                    <li><x-hub-card :href="route('audit.index')" title="Auditoria" text="Quem fez o quê, e quando." icon="shield" /></li>
                @endcan
            </ul>
        </section>
    @else
        <p class="text-sm text-stone-600">Use o menu para acessar as áreas liberadas para você.</p>
    @endfeature
    @if ($modules === [] && ! $user->can('core.usuario.view'))
        <x-alert class="mt-4">Nenhuma área liberada para o seu perfil. Fale com a administração da clínica.</x-alert>
    @endif
</x-layouts.app>
