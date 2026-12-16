{{-- Acesso rápido do Início: as telas da Operação da Pinhabel que a pessoa pode abrir e que já foram copiadas. --}}
@php
    $pagina = app(\App\Modules\Operacao\Pinhabel\Legado\PaginaLegado::class);
    $icones = [
        'agendamento' => 'calendar', 'cirurgica' => 'clipboard', 'agenda_cirurgica' => 'calendar', 'venda_produto' => 'receipt',
        'venda_protocolo' => 'receipt', 'injetaveis' => 'flask', 'entradas' => 'arrow-in', 'saidas' => 'arrow-out',
        'pagamentos' => 'layers', 'guia' => 'book', 'agenda_medicos' => 'calendar',
    ];
    $telas = app(\App\Core\Modules\Entitlements::class)->feature('operacao.pinhabel_painel') ? $pagina->telas(auth()->user()) : [];
@endphp
@foreach ($icones as $tela => $icone)
    @php($arquivo = \App\Modules\Operacao\Pinhabel\Legado\Telas::TELAS[$tela]['pagina'])
    @if (in_array($tela, $telas, true) && $arquivo !== null && $pagina->copiada($arquivo))
        <li><x-atalho :href="route('operacao_pinhabel.legado.pagina', ['pagina' => $arquivo])" :label="\App\Modules\Operacao\Pinhabel\Legado\Telas::TELAS[$tela]['label']" :icon="$icone" /></li>
    @endif
@endforeach
