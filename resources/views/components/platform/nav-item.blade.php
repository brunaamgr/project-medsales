@props(['href', 'icon', 'active' => false])
{{-- Item do menu da plataforma (PL01): ícone, texto e marca do item atual. --}}
<a href="{{ $href }}" @if ($active) aria-current="page" @endif {{ $attributes->class([
    'group relative flex items-center gap-3 rounded-lg px-3 py-2 text-sm transition',
    'bg-white/10 font-medium text-white' => $active,
    'text-stone-400 hover:bg-white/5 hover:text-white' => ! $active,
]) }}>
    @if ($active)
        <span aria-hidden="true" class="absolute inset-y-1.5 -left-3 w-1 rounded-r-full bg-brand-600"></span>
    @endif
    <x-icon :name="$icon" @class(['h-[18px] w-[18px] shrink-0', 'text-brand-100' => $active, 'text-stone-500 group-hover:text-stone-300' => ! $active]) />
    <span class="truncate">{{ $slot }}</span>
</a>
