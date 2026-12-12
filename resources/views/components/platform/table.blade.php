{{-- Tabela da plataforma (PL02): cabeçalho discreto, linhas finas e destaque ao passar o mouse. Vai dentro de um bloco "flush" ou sozinha. --}}
<div class="relative overflow-x-auto">
    <table {{ $attributes->class('w-full text-left text-[13.5px] [&_th]:px-3 sm:[&_th]:px-5 [&_th]:py-3.5 [&_th]:text-[11px] [&_th]:font-semibold [&_th]:uppercase [&_th]:tracking-[.8px] [&_th]:text-suave [&_td]:px-3 sm:[&_td]:px-5 [&_td]:py-3 [&_tbody_tr]:border-t [&_tbody_tr]:border-linha [&_tbody_tr]:transition-colors [&_tbody_tr:hover]:bg-[#fbfaf9]') }}>{{ $slot }}</table>
</div>
