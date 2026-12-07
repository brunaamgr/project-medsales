{{-- Acesso rápido do Início (PC01): as telas da Operação que a pessoa pode abrir, um clique até cada uma. --}}
@php
    $icones = [
        'agendamentos' => 'calendar', 'orcamentos' => 'receipt', 'exames' => 'flask', 'entradas' => 'arrow-in',
        'saidas' => 'arrow-out', 'painel_central' => 'layers', 'resumo_financeiro' => 'chart', 'estoque' => 'box', 'manual' => 'book',
    ];
    $telas = app(\App\Core\Modules\Entitlements::class)->feature('operacao.painel')
        ? app(\App\Modules\Operacao\Legado\PaginaLegado::class)->telas(auth()->user())
        : [];
@endphp
@foreach ($icones as $tela => $icone)
    @if (in_array($tela, $telas, true))
        <li><x-atalho :href="route('operacao.legado.pagina', ['pagina' => \App\Modules\Operacao\Legado\Telas::TELAS[$tela]['pagina']])" :label="\App\Modules\Operacao\Legado\Telas::TELAS[$tela]['label']" :icon="$icone" /></li>
    @endif
@endforeach
{{-- Linha Pinhabel (ADR 0018): parte do mesmo módulo, com os próprios itens. --}}
@include('operacao_pinhabel::dashboard.atalhos')
