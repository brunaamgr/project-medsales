@props(['label'])
{{-- Chave liga/desliga da plataforma (PL02). É um checkbox de verdade: vai no formulário e só vale ao salvar. --}}
<span class="relative inline-flex h-[26px] w-11 shrink-0">
    <input type="checkbox" aria-label="{{ $label }}" {{ $attributes->class('peer absolute inset-0 z-10 m-0 h-full w-full cursor-pointer opacity-0 disabled:cursor-not-allowed') }}>
    <span aria-hidden="true" class="absolute inset-0 rounded-full bg-[#dcd8d4] transition peer-checked:bg-[var(--cor,var(--color-terra))] peer-focus-visible:ring-3 peer-focus-visible:ring-terra-bg peer-disabled:opacity-50"></span>
    <span aria-hidden="true" class="absolute left-[3px] top-[3px] h-5 w-5 rounded-full bg-white shadow transition peer-checked:translate-x-[18px]"></span>
</span>
