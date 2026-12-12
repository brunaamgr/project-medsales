@props(['href' => null, 'variant' => 'primary', 'icon' => null, 'size' => 'md'])
{{-- Botão da plataforma (PL02): primário (escuro), terracota, secundário, perigo ou discreto; com href vira link. --}}
@php($classes = [
    'inline-flex items-center justify-center gap-2 whitespace-nowrap border font-semibold transition disabled:cursor-not-allowed disabled:opacity-50',
    'rounded-[10px] px-3.5 py-2 text-[13px]' => $size === 'md',
    'rounded-lg px-2.5 py-1.5 text-[12.5px]' => $size === 'sm',
    'border-tinta bg-tinta text-white hover:bg-[#2c3038]' => $variant === 'primary',
    'border-terra bg-terra text-white hover:border-terra-esc hover:bg-terra-esc' => $variant === 'terra',
    'border-linha bg-white text-tinta hover:bg-[#faf9f8]' => $variant === 'secondary',
    'border-[#b8443c] bg-[#b8443c] text-white hover:bg-[#9c3a33]' => $variant === 'danger',
    'border-transparent text-suave hover:bg-[#f3f1ef] hover:text-tinta' => $variant === 'ghost',
])
@if ($href)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>@if ($icon)<x-icon :name="$icon" class="h-4 w-4" />@endif{{ $slot }}</a>
@else
    <button {{ $attributes->merge(['type' => 'submit'])->class($classes) }}>@if ($icon)<x-icon :name="$icon" class="h-4 w-4" />@endif{{ $slot }}</button>
@endif
