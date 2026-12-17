{{-- Painel Comercial no acesso rápido do Início (ADR 0021). --}}
@feature('painelcomercial.painel')
    @can('painelcomercial.painel.manage')
        <li><x-atalho :href="route('painelcomercial.pagina')" label="Painel Comercial" icon="chart" /></li>
    @endcan
    @can('painelcomercial.individual.view')
        @if (\App\Modules\PainelComercial\Models\Vendedora::ehDe((int) auth()->id()))
            <li><x-atalho :href="route('painelcomercial.meu')" label="Minha bonificação" icon="chart" /></li>
        @endif
    @endcan
@endfeature
