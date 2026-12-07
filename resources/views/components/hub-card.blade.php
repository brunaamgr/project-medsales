@props(['href', 'title', 'text', 'icon'])
{{-- Card grande do Início, no acabamento dos cards da Operação (fio na cor do cliente no topo). --}}
<a href="{{ $href }}" class="group relative flex h-full gap-4 overflow-hidden rounded-2xl border border-stone-200 bg-white p-5 shadow-[0_1px_3px_rgba(0,0,0,.04)] transition hover:-translate-y-0.5 hover:shadow-md">
    <span aria-hidden="true" class="absolute inset-x-0 top-0 h-0.5 bg-gradient-to-r from-transparent via-brand-600/60 to-transparent opacity-60 transition group-hover:opacity-100"></span>
    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-700"><x-icon :name="$icon" /></span>
    <span class="min-w-0 flex-1">
        <span class="flex items-center justify-between gap-2 font-titulo text-xl font-semibold text-stone-900">{{ $title }}<span aria-hidden="true" class="font-painel text-base text-brand-600 transition group-hover:translate-x-1">→</span></span>
        <span class="mt-1 block text-sm leading-relaxed text-stone-600">{{ $text }}</span>
    </span>
</a>
