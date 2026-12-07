{{-- Itens da Operação no menu lateral do painel do cliente (PC01). Cada um só aparece com a funcionalidade e a permissão. --}}
@if (app(\App\Modules\Operacao\Legado\PaginaLegado::class)->temAcesso(auth()->user()))
    <x-painel-link :href="route('operacao.home')" :active="request()->routeIs('operacao.home', 'operacao.legado.*')" icon="grid">Gestão Operacional</x-painel-link>
@endif
{{-- Linha Pinhabel (ADR 0018): parte do mesmo módulo, com os próprios itens. --}}
@include('operacao_pinhabel::menu')
