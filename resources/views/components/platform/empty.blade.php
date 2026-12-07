@props(['icon' => 'list'])
{{-- Lista vazia (PL01). --}}
<div {{ $attributes->class('flex flex-col items-center gap-2 px-5 py-10 text-center') }}>
    <span class="flex h-10 w-10 items-center justify-center rounded-full bg-stone-100 text-stone-500"><x-icon :name="$icon" class="h-5 w-5" /></span>
    <p class="text-sm text-stone-500">{{ $slot }}</p>
</div>
