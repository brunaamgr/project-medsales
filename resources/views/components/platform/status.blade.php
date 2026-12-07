@props(['tone' => 'neutral'])
{{-- Selo com ponto colorido (PL01): success, danger, warning ou neutral. --}}
<span {{ $attributes->class([
    'inline-flex items-center gap-1.5 whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset',
    'bg-emerald-50 text-emerald-700 ring-emerald-600/20' => $tone === 'success',
    'bg-red-50 text-red-700 ring-red-600/20' => $tone === 'danger',
    'bg-amber-50 text-amber-800 ring-amber-600/20' => $tone === 'warning',
    'bg-stone-100 text-stone-600 ring-stone-500/20' => $tone === 'neutral',
]) }}>
    <span aria-hidden="true" @class([
        'h-1.5 w-1.5 rounded-full',
        'bg-emerald-500' => $tone === 'success',
        'bg-red-500' => $tone === 'danger',
        'bg-amber-500' => $tone === 'warning',
        'bg-stone-400' => $tone === 'neutral',
    ])></span>{{ $slot }}
</span>
