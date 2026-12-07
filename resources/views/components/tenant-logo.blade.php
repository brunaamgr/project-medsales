@props(['tenant', 'size' => 'h-10 w-10'])
@php($brand = \App\Core\Tenancy\Branding::of($tenant))
@if ($brand->logoPath)
    <img src="{{ app(\App\Core\Tenancy\TenantContext::class)->isPlatform() ? route('platform.tenants.branding.logo', $tenant) : route('branding.logo') }}?v={{ $brand->version }}" alt="Logo de {{ $tenant->name }}" {{ $attributes->class([$size, 'shrink-0 rounded-md bg-white object-contain p-1']) }}>
@else
    <span aria-hidden="true" {{ $attributes->class([$size, 'flex shrink-0 items-center justify-center rounded-md font-semibold text-white', app(\App\Core\Tenancy\TenantContext::class)->isPlatform() ? 'bg-stone-700' : 'bg-brand-600']) }}>{{ mb_strtoupper(mb_substr($brand->shortName, 0, 1)) }}</span>
@endif
