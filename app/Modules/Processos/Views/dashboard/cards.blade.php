{{-- Card de Processos e Rotinas no Início do cliente (ADR 0021). --}}
@feature('processos.painel')
    @can('processos.painel.view')
        <li><x-hub-card :href="route('processos.pagina')" title="Processos e Rotinas" text="POPs, rotina diária da equipe e jornada do paciente." icon="book" /></li>
    @endcan
@endfeature
