@props(['status'])
{{-- Situação do cliente na plataforma (PL01). --}}
<x-platform.status :tone="$status === 'active' ? 'success' : 'danger'">{{ $status === 'active' ? 'ativo' : 'suspenso' }}</x-platform.status>
