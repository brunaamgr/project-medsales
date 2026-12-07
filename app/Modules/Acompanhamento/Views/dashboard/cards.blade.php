{{-- Card do Acompanhamento no Início do cliente (ADR 0019). --}}
@feature('acompanhamento.painel')
    @can('acompanhamento.painel.view')
        <li><x-hub-card :href="route('acompanhamento.home')" title="Acompanhamento" text="Pacientes em programa, agenda, fichas e respostas do app." icon="heart" /></li>
    @endcan
@endfeature
