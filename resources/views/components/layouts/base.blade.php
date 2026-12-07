@props(['title' => null, 'theme' => null])
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title ? $title.' · ' : '' }}{{ app(\App\Core\Tenancy\TenantContext::class)->current()?->name ?? config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    {{ $head ?? '' }}
    @php($brandTenant = app(\App\Core\Tenancy\TenantContext::class)->current())
    @if ($brandTenant)
        @php($brand = \App\Core\Tenancy\Branding::of($brandTenant))
        <link rel="stylesheet" href="{{ route('branding.theme') }}?v={{ $brand->version }}">
        <meta name="theme-color" content="{{ $brand->primary() }}">
        <meta name="apple-mobile-web-app-title" content="{{ $brand->shortName }}">
        @if ($brand->logoPath)
            <link rel="icon" type="image/png" href="{{ route('branding.logo') }}?v={{ $brand->version }}">
            <link rel="apple-touch-icon" href="{{ route('branding.logo') }}?v={{ $brand->version }}">
        @endif
    @endif
    @if ($theme)
        {{-- Prévia de um cliente no painel: só a tela de identidade usa. --}}
        <link rel="stylesheet" href="{{ $theme }}">
    @endif
</head>
<body {{ $attributes->class(['min-h-screen bg-stone-50 text-stone-900 antialiased']) }}>
    {{ $slot }}
</body>
</html>
