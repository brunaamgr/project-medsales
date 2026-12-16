{{-- Bonificações no menu lateral do painel do cliente (ADR 0021). --}}
@feature('bonificacoes.painel')
    @can('bonificacoes.painel.manage')
        <x-painel-link :href="route('bonificacoes.pagina')" :active="request()->routeIs('bonificacoes.*')" icon="chart">Bonificações</x-painel-link>
    @endcan
@endfeature
