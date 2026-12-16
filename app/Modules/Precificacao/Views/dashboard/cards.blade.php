{{-- Card de Precificação no Início do cliente (ADR 0021). --}}
@feature('precificacao.painel')
    @can('precificacao.painel.manage')
        <li><x-hub-card :href="route('precificacao.pagina')" title="Precificação" text="Custos, preços, protocolos e propostas da clínica." icon="receipt" /></li>
    @endcan
@endfeature
