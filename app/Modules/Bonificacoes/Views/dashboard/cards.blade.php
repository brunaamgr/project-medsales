{{-- Card de Bonificações no Início do cliente (ADR 0021). --}}
@feature('bonificacoes.painel')
    @can('bonificacoes.painel.manage')
        <li><x-hub-card :href="route('bonificacoes.pagina')" title="Bonificações" text="Simulador do programa de bonificação da equipe." icon="chart" /></li>
    @endcan
@endfeature
