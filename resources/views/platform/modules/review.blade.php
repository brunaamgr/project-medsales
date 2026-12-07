<x-layouts.platform :title="'Conferir liberação · '.$module->name" subtitle="Confira o que muda antes de confirmar. Vale na hora."
    :breadcrumbs="['Módulos' => route('platform.catalog.index'), $module->name => route('platform.catalog.show', $module->slug)]">
    <x-platform.panel title="Mudanças" description="Desligar bloqueia o acesso e não apaga dados." flush>
        <x-platform.table>
            <thead><tr><th>Cliente</th><th>Liga</th><th>Desliga</th></tr></thead>
            <tbody class="align-top">
                @foreach ($changes as $change)
                    <tr>
                        <td class="font-medium text-stone-900">{{ $change->tenant->name }}</td>
                        <td class="text-emerald-800">{{ implode(', ', $change->on) ?: '—' }}</td>
                        <td class="text-red-800">{{ implode(', ', $change->off) ?: '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </x-platform.table>
    </x-platform.panel>

    <form method="POST" action="{{ route('platform.catalog.apply', $module->slug) }}" class="mt-6 flex flex-wrap items-center gap-3">
        @csrf @method('PUT')
        @foreach ($changes as $change)
            <input type="hidden" name="seen[{{ $change->tenant->public_id }}]" value="{{ $change->fingerprint }}">
        @endforeach
        @foreach ($input as $id => $row)
            <input type="hidden" name="tenants[{{ $id }}][module]" value="{{ $row['module'] ? 1 : 0 }}">
            @foreach ($row['features'] as $feature)
                <input type="hidden" name="tenants[{{ $id }}][features][]" value="{{ $feature }}">
            @endforeach
        @endforeach
        <x-platform.button icon="check-circle">Confirmar liberação</x-platform.button>
        <x-platform.button variant="ghost" :href="route('platform.catalog.show', $module->slug)">Voltar sem salvar</x-platform.button>
    </form>
</x-layouts.platform>
