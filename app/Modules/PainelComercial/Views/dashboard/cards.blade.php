{{-- Card de Painel Comercial no Início do cliente (ADR 0021). --}}
@feature('painelcomercial.painel')
    @can('painelcomercial.painel.manage')
        <li><x-hub-card :href="route('painelcomercial.pagina')" title="Painel Comercial" text="Metas, bonificação das vendedoras e previsão do que já está marcado." icon="chart" /></li>
    @endcan
    @can('painelcomercial.individual.view')
        @if (\App\Modules\PainelComercial\Models\Vendedora::ehDe((int) auth()->id()))
            <li><x-hub-card :href="route('painelcomercial.meu')" title="Minha bonificação" text="Suas vendas do mês, a bonificação e o plano de desenvolvimento." icon="chart" /></li>
        @endif
    @endcan
@endfeature
