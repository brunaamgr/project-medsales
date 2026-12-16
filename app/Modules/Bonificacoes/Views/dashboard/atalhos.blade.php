{{-- Bonificações no acesso rápido do Início (ADR 0021). --}}
@feature('bonificacoes.painel')
    @can('bonificacoes.painel.manage')
        <li><x-atalho :href="route('bonificacoes.pagina')" label="Bonificações" icon="chart" /></li>
    @endcan
@endfeature
