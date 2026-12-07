@props(['label', 'value', 'suffix' => null, 'icon', 'tone' => 'brand', 'hint' => null])
{{-- Número da Visão geral (PL01). --}}
<div {{ $attributes->class('flex items-start gap-4 rounded-2xl border border-stone-200/80 bg-white p-5 shadow-[0_1px_2px_rgba(16,24,40,.04)]') }}>
    <span @class([
        'flex h-11 w-11 shrink-0 items-center justify-center rounded-xl',
        'bg-brand-50 text-brand-700' => $tone === 'brand',
        'bg-amber-50 text-amber-700' => $tone === 'amber',
        'bg-sky-50 text-sky-700' => $tone === 'sky',
    ])><x-icon :name="$icon" class="h-5 w-5" /></span>
    <div class="min-w-0">
        <dt class="text-sm font-medium text-stone-500">{{ $label }}</dt>
        <dd class="mt-1 text-3xl font-semibold tracking-tight text-stone-900">{{ $value }}@if ($suffix)<span class="ml-1 text-base font-normal text-stone-500">{{ $suffix }}</span>@endif</dd>
        @if ($hint)<p class="mt-1 text-xs text-stone-500">{{ $hint }}</p>@endif
    </div>
</div>
