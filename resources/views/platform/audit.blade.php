<x-layouts.platform title="Auditoria da plataforma" subtitle="Tudo o que foi feito na administração, do mais recente para o mais antigo.">
    <x-platform.panel title="Registros" flush>
        @if ($logs->isEmpty())
            <x-platform.empty icon="shield">Nenhum registro.</x-platform.empty>
        @else
            <x-platform.table>
                <thead><tr><th>Quando</th><th>Ação</th><th>Recurso</th><th>Usuário</th><th>IP</th><th>Resultado</th></tr></thead>
                <tbody>
                    @foreach ($logs as $log)
                        <tr>
                            <td class="whitespace-nowrap text-stone-600">{{ \App\Shared\Support\LocalTime::format($log->created_at) }}</td>
                            <td><code class="rounded bg-stone-100 px-1.5 py-0.5 text-xs text-stone-800">{{ $log->action }}</code></td>
                            <td class="text-stone-600">{{ $log->resource_type ? $log->resource_type.' '.$log->resource_id : '—' }}</td>
                            <td class="text-stone-600">{{ $log->actor_id ? '#'.$log->actor_id : '—' }}</td>
                            <td class="whitespace-nowrap text-stone-600">{{ $log->ip ?? '—' }}</td>
                            <td><x-platform.status :tone="$log->result === 'success' ? 'success' : 'danger'">{{ $log->result }}</x-platform.status></td>
                        </tr>
                    @endforeach
                </tbody>
            </x-platform.table>
            @if ($logs->hasPages())
                <div class="border-t border-stone-100 px-5 py-4">{{ $logs->links() }}</div>
            @endif
        @endif
    </x-platform.panel>
</x-layouts.platform>
