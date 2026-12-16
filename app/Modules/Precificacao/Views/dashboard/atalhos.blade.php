{{-- Precificação no acesso rápido do Início (ADR 0021). --}}
@feature('precificacao.painel')
    @can('precificacao.painel.manage')
        <li><x-atalho :href="route('precificacao.pagina')" label="Precificação" icon="receipt" /></li>
    @endcan
@endfeature
