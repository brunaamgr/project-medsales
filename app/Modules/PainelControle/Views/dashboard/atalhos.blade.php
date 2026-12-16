{{-- Painel de Controle no acesso rápido do Início (ADR 0021). --}}
@feature('painelcontrole.painel')
    @can('painelcontrole.painel.view')
        <li><x-atalho :href="route('painelcontrole.pagina')" label="Painel de Controle" icon="grid" /></li>
    @endcan
@endfeature
