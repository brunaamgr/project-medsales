{{-- Card de Painel de Controle no Início do cliente (ADR 0021). --}}
@feature('painelcontrole.painel')
    @can('painelcontrole.painel.view')
        <li><x-hub-card :href="route('painelcontrole.pagina')" title="Painel de Controle" text="Consultas, cirurgias, faturamento e despesas em um lugar só." icon="grid" /></li>
    @endcan
@endfeature
