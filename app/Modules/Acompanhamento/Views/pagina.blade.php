{{-- Acompanhamento copiado da produção (ADR 0013): só monta a tela React; o resto vem da API. --}}
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="{{ $contexto['csrf'] }}">
    <title>{{ $titulo }}</title>
    <script nonce="{{ $nonce }}">window.AC_CONTEXTO = @json($contexto);</script>
    @viteReactRefresh
    @vite('resources/acompanhamento/entrada.tsx')
</head>
<body>
    <div id="acompanhamento"></div>
</body>
</html>
