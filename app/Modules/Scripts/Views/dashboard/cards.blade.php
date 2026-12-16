{{-- Card de Scripts do Comercial no Início do cliente (ADR 0021). --}}
@feature('scripts.painel')
    @can('scripts.painel.view')
        <li><x-hub-card :href="route('scripts.pagina')" title="Scripts do Comercial" text="Mensagens prontas, cadências e vídeos por profissional." icon="list" /></li>
    @endcan
@endfeature
