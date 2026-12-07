@props(['href' => null, 'variant' => 'primary', 'icon' => null])
{{-- Botão da plataforma (PL01): primário, secundário, perigo ou discreto; com href vira link. --}}
@php($classes = [
    'inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-lg px-3.5 py-2 text-sm font-medium transition disabled:cursor-not-allowed disabled:opacity-50',
    'bg-brand-600 text-white shadow-sm hover:bg-brand-700' => $variant === 'primary',
    'bg-white text-stone-700 shadow-sm ring-1 ring-inset ring-stone-300 hover:bg-stone-50' => $variant === 'secondary',
    'bg-red-600 text-white shadow-sm hover:bg-red-700' => $variant === 'danger',
    'text-stone-600 hover:bg-stone-100 hover:text-stone-900' => $variant === 'ghost',
])
@if ($href)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>@if ($icon)<x-icon :name="$icon" class="h-4 w-4" />@endif{{ $slot }}</a>
@else
    <button {{ $attributes->merge(['type' => 'submit'])->class($classes) }}>@if ($icon)<x-icon :name="$icon" class="h-4 w-4" />@endif{{ $slot }}</button>
@endif
