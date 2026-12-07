@if ($platform)
    <x-layouts.platform :title="'Identidade visual · '.$tenant->name" :theme="route('platform.tenants.branding.theme', $tenant).'?v='.$branding->version">
        <x-slot:actions><a class="text-sm text-brand-700 underline" href="{{ route('platform.tenants.show', $tenant) }}">Voltar ao cliente</a></x-slot:actions>
        @include('branding.form', ['action' => route('platform.tenants.branding.update', $tenant), 'logoUrl' => route('platform.tenants.branding.logo', $tenant)])
    </x-layouts.platform>
@else
    <x-layouts.app title="Identidade visual">
        <x-flash />
        @include('branding.form', ['action' => route('branding.update'), 'logoUrl' => route('branding.logo')])
    </x-layouts.app>
@endif
