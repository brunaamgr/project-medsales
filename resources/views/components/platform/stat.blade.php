@props(['label', 'value', 'suffix' => null, 'icon', 'tone' => 'brand', 'hint' => null])
{{-- Número da Visão geral (PL02): rótulo com ícone discreto e valor grande. --}}
<div {{ $attributes->class('flex flex-col gap-1.5 rounded-[14px] border border-linha bg-white px-[18px] py-4') }}>
    <dt class="flex items-center gap-2.5 text-[12.5px] font-medium text-suave">
        <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-[#f3f1ef] text-suave"><x-icon :name="$icon" class="h-[15px] w-[15px]" /></span>
        {{ $label }}
    </dt>
    <dd class="whitespace-nowrap text-2xl font-bold tracking-[-0.5px]">{{ $value }}@if ($suffix)<span class="ml-1 text-sm font-medium text-suave">{{ $suffix }}</span>@endif</dd>
    @if ($hint)<p class="text-[11.5px] font-medium text-suave">{{ $hint }}</p>@endif
</div>
