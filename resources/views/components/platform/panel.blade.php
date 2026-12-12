@props(['title' => null, 'description' => null, 'flush' => false])
{{-- Bloco da plataforma (PL02): cartão branco com linha fina; título, descrição e ações no topo; "flush" tira o espaço interno (tabelas). --}}
<section {{ $attributes->class('scroll-mt-6 overflow-hidden rounded-[14px] border border-linha bg-white') }}>
    @if ($title || isset($actions))
        <header class="flex flex-wrap items-start justify-between gap-3 border-b border-linha px-5 py-4">
            <div class="min-w-0">
                @if ($title)<h2 class="text-[15px] font-semibold">{{ $title }}</h2>@endif
                @if ($description)<p class="mt-0.5 text-[12.5px] text-suave">{{ $description }}</p>@endif
            </div>
            {{ $actions ?? '' }}
        </header>
    @endif
    <div @class(['p-5' => ! $flush])>{{ $slot }}</div>
</section>
