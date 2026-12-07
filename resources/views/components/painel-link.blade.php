@props(['href', 'active' => false, 'icon' => null])
{{-- Item do menu lateral do painel do cliente (PC01): ícone, texto e marca do item ativo na cor do cliente. --}}
<a href="{{ $href }}" @if ($active) aria-current="page" @endif {{ $attributes->class([
    'group relative flex items-center gap-3 rounded-lg px-3 py-2 text-[13.5px] transition',
    'bg-brand-50 font-medium text-brand-700' => $active,
    'text-stone-600 hover:bg-stone-100 hover:text-stone-900' => ! $active,
]) }}>
    @if ($active)
        <span aria-hidden="true" class="absolute inset-y-1.5 left-0 w-0.5 rounded-full bg-brand-600"></span>
    @endif
    @if ($icon)
        <x-icon :name="$icon" @class(['h-[18px] w-[18px] shrink-0', 'text-brand-600' => $active, 'text-stone-400 group-hover:text-stone-600' => ! $active]) />
    @endif
    <span class="truncate">{{ $slot }}</span>
</a>
