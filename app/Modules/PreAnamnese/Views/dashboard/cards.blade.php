{{-- Card da Pré-anamnese no Início do cliente (ADR 0020): as Respostas, com o submódulo e a permissão. --}}
@feature('preanamnese.respostas')
    @can('preanamnese.respostas.view')
        <li><x-hub-card :href="route('preanamnese.pagina')" title="Pré-anamnese" text="Respostas das pacientes, anexos e o formulário público." icon="clipboard" /></li>
    @endcan
@endfeature
