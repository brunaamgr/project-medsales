@props(['href', 'label', 'icon'])
{{-- Atalho do Início (PC01): um clique até a tela. --}}
<a href="{{ $href }}" class="group flex items-center gap-3 rounded-xl border border-stone-200 bg-white px-4 py-3 shadow-[0_1px_2px_rgba(0,0,0,.03)] transition hover:-translate-y-0.5 hover:border-brand-600/40 hover:shadow-md">
    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-brand-50 text-brand-700 transition group-hover:bg-brand-600 group-hover:text-white"><x-icon :name="$icon" class="h-[18px] w-[18px]" /></span>
    <span class="min-w-0 truncate text-sm font-medium text-stone-800">{{ $label }}</span>
</a>
