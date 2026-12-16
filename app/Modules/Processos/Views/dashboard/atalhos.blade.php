{{-- Processos e Rotinas no acesso rápido do Início (ADR 0021). --}}
@feature('processos.painel')
    @can('processos.painel.view')
        <li><x-atalho :href="route('processos.pagina')" label="Processos e Rotinas" icon="book" /></li>
    @endcan
@endfeature
