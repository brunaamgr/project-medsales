{{-- Painel Comercial no menu lateral do painel do cliente (ADR 0021). A vendedora ligada a um usuário vê o painel dela. --}}
@feature('painelcomercial.painel')
    @can('painelcomercial.painel.manage')
        <x-painel-link :href="route('painelcomercial.pagina')" :active="request()->routeIs('painelcomercial.*') && ! request()->routeIs('painelcomercial.meu*')" icon="chart">Painel Comercial</x-painel-link>
    @endcan
    @can('painelcomercial.individual.view')
        @if (\App\Modules\PainelComercial\Models\Vendedora::ehDe((int) auth()->id()))
            <x-painel-link :href="route('painelcomercial.meu')" :active="request()->routeIs('painelcomercial.meu*')" icon="chart">Minha bonificação</x-painel-link>
        @endif
    @endcan
@endfeature
