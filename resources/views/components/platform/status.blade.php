@props(['tone' => 'neutral'])
{{-- Selo da plataforma (PL02): success, danger, warning ou neutral. --}}
<span {{ $attributes->class([
    'inline-flex items-center gap-1.5 whitespace-nowrap rounded-full px-2.5 py-1 text-[11px] font-semibold',
    'bg-[#e7f4ec] text-[#3f8f62]' => $tone === 'success',
    'bg-[#f4e4e2] text-[#a5433b]' => $tone === 'danger',
    'bg-[#fdf1dc] text-[#c27c12]' => $tone === 'warning',
    'bg-[#f1efed] text-suave' => $tone === 'neutral',
]) }}>{{ $slot }}</span>
