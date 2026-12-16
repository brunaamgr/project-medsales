{{-- Processos e Rotinas no menu lateral do painel do cliente (ADR 0021). --}}
@feature('processos.painel')
    @can('processos.painel.view')
        <x-painel-link :href="route('processos.pagina')" :active="request()->routeIs('processos.*')" icon="book">Processos e Rotinas</x-painel-link>
    @endcan
@endfeature
