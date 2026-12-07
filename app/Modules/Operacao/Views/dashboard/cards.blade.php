@if (app(\App\Modules\Operacao\Legado\PaginaLegado::class)->temAcesso(auth()->user()))
    <li><x-hub-card :href="route('operacao.home')" title="Gestão Operacional" text="Agendamentos, orçamentos, entradas, saídas, exames, estoque e painel central." icon="grid" /></li>
@endif
{{-- Linha Pinhabel (ADR 0018): parte do mesmo módulo, com os próprios itens. --}}
@include('operacao_pinhabel::dashboard.cards')
