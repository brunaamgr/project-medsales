@props(['tenant'])
{{-- Faixa colorida do cliente (PL02), na cor da identidade visual. Vai como SVG porque a CSP não aceita style inline. --}}
@php($cor = \App\Core\Tenancy\Branding::of($tenant)->chosenColor)
<div {{ $attributes->class('relative overflow-hidden') }}>
    <svg aria-hidden="true" class="absolute inset-0 h-full w-full" preserveAspectRatio="none" viewBox="0 0 100 10">
        <rect width="100" height="10" fill="{{ $cor }}"/>
        <circle cx="88" cy="1" r="9" fill="#fff" fill-opacity=".12"/>
    </svg>
    {{ $slot }}
</div>
