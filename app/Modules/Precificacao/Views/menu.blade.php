{{-- Precificação no menu lateral do painel do cliente (ADR 0021). --}}
@feature('precificacao.painel')
    @can('precificacao.painel.manage')
        <x-painel-link :href="route('precificacao.pagina')" :active="request()->routeIs('precificacao.*')" icon="receipt">Precificação</x-painel-link>
    @endcan
@endfeature
