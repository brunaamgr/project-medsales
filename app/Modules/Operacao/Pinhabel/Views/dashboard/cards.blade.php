@if (app(\App\Modules\Operacao\Pinhabel\Legado\PaginaLegado::class)->temAcesso(auth()->user()))
    <li><x-hub-card :href="route('operacao_pinhabel.home')" title="Gestão Operacional" text="Agendamentos, cirurgias, vendas, injetáveis, entradas, saídas e painel central." icon="grid" /></li>
@endif
