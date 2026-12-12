@props(['href', 'icon', 'active' => false, 'count' => null])
{{-- Item do menu da plataforma (PL02): ícone, texto, contador e marca do item atual. Com o menu recolhido, só o ícone (o texto vira dica). --}}
<a href="{{ $href }}" title="{{ trim($slot) }}" @if ($active) aria-current="page" @endif {{ $attributes->class([
    'nav-item group flex h-10 items-center gap-3 rounded-lg px-3 text-[13.5px] transition',
    'bg-[#f3f1ef] font-semibold text-tinta' => $active,
    'font-medium text-suave hover:bg-[#f6f5f3] hover:text-tinta' => ! $active,
]) }}>
    <x-icon :name="$icon" @class(['h-[18px] w-[18px] shrink-0', 'text-terra' => $active]) />
    <span class="so-aberto flex-1 truncate">{{ $slot }}</span>
    @if ($count !== null)
        <span @class(['so-aberto rounded-full px-2 py-px text-[11px] font-bold', 'bg-white text-suave' => $active, 'bg-[#e9e6e3] text-suave' => ! $active])>{{ $count }}</span>
    @endif
</a>
