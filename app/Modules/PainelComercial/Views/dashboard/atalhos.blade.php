{{-- Painel Comercial no acesso rápido do Início (ADR 0021). --}}
@feature('painelcomercial.painel')
    @can('painelcomercial.painel.manage')
        <li><x-atalho :href="route('painelcomercial.pagina')" label="Painel Comercial" icon="chart" /></li>
    @endcan
@endfeature
