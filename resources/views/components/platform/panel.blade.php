@props(['title' => null, 'description' => null, 'flush' => false])
{{-- Bloco da plataforma (PL01): título, descrição e ações no topo; "flush" tira o espaço interno (tabelas). --}}
<section {{ $attributes->class('scroll-mt-6 overflow-hidden rounded-2xl border border-stone-200/80 bg-white shadow-[0_1px_2px_rgba(16,24,40,.04)]') }}>
    @if ($title || isset($actions))
        <header class="flex flex-wrap items-start justify-between gap-3 border-b border-stone-100 px-5 py-4">
            <div class="min-w-0">
                @if ($title)<h2 class="text-base font-semibold text-stone-900">{{ $title }}</h2>@endif
                @if ($description)<p class="mt-0.5 text-sm text-stone-500">{{ $description }}</p>@endif
            </div>
            {{ $actions ?? '' }}
        </header>
    @endif
    <div @class(['p-5' => ! $flush])>{{ $slot }}</div>
</section>
