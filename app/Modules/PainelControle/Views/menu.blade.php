{{-- Painel de Controle no menu lateral do painel do cliente (ADR 0021). --}}
@feature('painelcontrole.painel')
    @can('painelcontrole.painel.view')
        <x-painel-link :href="route('painelcontrole.pagina')" :active="request()->routeIs('painelcontrole.*')" icon="grid">Painel de Controle</x-painel-link>
    @endcan
@endfeature
