@props(['status'])
{{-- Situação do cliente na plataforma (PL02). --}}
<x-platform.status {{ $attributes }} :tone="$status === 'active' ? 'success' : 'danger'">{{ $status === 'active' ? 'Ativo' : 'Suspenso' }}</x-platform.status>
