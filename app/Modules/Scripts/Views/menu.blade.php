{{-- Scripts do Comercial no menu lateral do painel do cliente (ADR 0021). --}}
@feature('scripts.painel')
    @can('scripts.painel.view')
        <x-painel-link :href="route('scripts.pagina')" :active="request()->routeIs('scripts.*')" icon="list">Scripts do Comercial</x-painel-link>
    @endcan
@endfeature
