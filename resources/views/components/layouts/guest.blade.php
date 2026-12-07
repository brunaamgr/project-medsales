@props(['title'])
@php($context = app(\App\Core\Tenancy\TenantContext::class))
<x-layouts.base :title="$title">
    <main class="mx-auto flex min-h-screen w-full max-w-sm flex-col justify-center px-4 py-10">
        @if ($context->current())
            <div class="mb-2 flex items-center gap-3">
                <x-tenant-logo :tenant="$context->current()" size="h-14 w-14" />
                <p class="font-semibold text-brand-700">{{ $context->current()->name }}</p>
            </div>
        @else
            <p class="text-sm font-medium text-brand-700">Administração da plataforma</p>
        @endif
        <h1 class="mt-1 mb-6 text-2xl font-semibold">{{ $title }}</h1>

        @if (session('status'))
            <x-alert class="mb-4">{{ session('status') }}</x-alert>
        @endif

        {{ $slot }}
    </main>
</x-layouts.base>
