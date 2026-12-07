{{-- Tabela da plataforma (PL01): cabeçalho discreto, linhas com destaque ao passar o mouse. Vai dentro de um bloco "flush" ou sozinha. --}}
<div class="overflow-x-auto">
    <table {{ $attributes->class('w-full text-left text-sm [&_thead]:bg-stone-50/80 [&_th]:px-3 sm:[&_th]:px-5 [&_th]:py-3 [&_th]:text-xs [&_th]:font-semibold [&_th]:uppercase [&_th]:tracking-wide [&_th]:text-stone-500 [&_td]:px-3 sm:[&_td]:px-5 [&_td]:py-3.5 [&_tbody_tr]:border-t [&_tbody_tr]:border-stone-100 [&_tbody_tr]:transition-colors [&_tbody_tr:hover]:bg-stone-50/70') }}>{{ $slot }}</table>
</div>
