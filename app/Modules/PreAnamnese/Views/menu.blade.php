{{-- Pré-anamnese no menu lateral do painel do cliente (ADR 0020): as Respostas, com o submódulo e a permissão. --}}
@feature('preanamnese.respostas')
    @can('preanamnese.respostas.view')
        <x-painel-link :href="route('preanamnese.pagina')" :active="request()->routeIs('preanamnese.pagina', 'preanamnese.api', 'preanamnese.arquivo')" icon="clipboard">Pré-anamnese</x-painel-link>
    @endcan
@endfeature
