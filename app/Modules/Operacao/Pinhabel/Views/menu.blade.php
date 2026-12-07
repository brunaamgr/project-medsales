{{-- Item da Operação da Pinhabel no menu lateral do painel do cliente (ADR 0015). --}}
@if (app(\App\Modules\Operacao\Pinhabel\Legado\PaginaLegado::class)->temAcesso(auth()->user()))
    <x-painel-link :href="route('operacao_pinhabel.home')" :active="request()->routeIs('operacao_pinhabel.*')" icon="grid">Gestão Operacional</x-painel-link>
@endif
