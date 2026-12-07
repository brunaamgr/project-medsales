{{-- Acompanhamento no menu lateral do painel do cliente (ADR 0019). Só com a base da linha e a permissão. --}}
@feature('acompanhamento.painel')
    @can('acompanhamento.painel.view')
        <x-painel-link :href="route('acompanhamento.home')" :active="request()->routeIs('acompanhamento.*')" icon="heart">Acompanhamento</x-painel-link>
    @endcan
@endfeature
