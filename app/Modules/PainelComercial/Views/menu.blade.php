{{-- Painel Comercial no menu lateral do painel do cliente (ADR 0021). --}}
@feature('painelcomercial.painel')
    @can('painelcomercial.painel.manage')
        <x-painel-link :href="route('painelcomercial.pagina')" :active="request()->routeIs('painelcomercial.*')" icon="chart">Painel Comercial</x-painel-link>
    @endcan
@endfeature
