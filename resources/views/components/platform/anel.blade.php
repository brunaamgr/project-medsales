@props(['value', 'total'])
{{-- Anel de progresso (PL02): "x de y" num círculo. --}}
@php($pct = $total > 0 ? round($value / $total * 100) : 0)
<span {{ $attributes->class('relative inline-block h-[54px] w-[54px] shrink-0') }}>
    <svg width="54" height="54" viewBox="0 0 36 36" aria-hidden="true">
        <circle cx="18" cy="18" r="15.9" fill="none" stroke="#f1efed" stroke-width="3.5"/>
        <circle cx="18" cy="18" r="15.9" fill="none" stroke="var(--color-terra)" stroke-width="3.5" stroke-linecap="round" stroke-dasharray="{{ $pct }} 100" transform="rotate(-90 18 18)"/>
    </svg>
    <b class="absolute inset-0 grid place-items-center text-[13px] font-extrabold">{{ $value }}</b>
</span>
