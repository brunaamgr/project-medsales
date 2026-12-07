{{-- Acesso rápido do Início (ADR 0020): as Respostas da Pré-anamnese. --}}
@feature('preanamnese.respostas')
    @can('preanamnese.respostas.view')
        <li><x-atalho :href="route('preanamnese.pagina')" label="Pré-anamnese" icon="clipboard" /></li>
    @endcan
@endfeature
