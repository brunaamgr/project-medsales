{{-- Scripts do Comercial no acesso rápido do Início (ADR 0021). --}}
@feature('scripts.painel')
    @can('scripts.painel.view')
        <li><x-atalho :href="route('scripts.pagina')" label="Scripts do Comercial" icon="list" /></li>
    @endcan
@endfeature
