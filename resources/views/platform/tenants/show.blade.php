<x-layouts.platform :title="$tenant->name" :breadcrumbs="['Clientes' => route('platform.tenants.index')]">
    <x-slot:actions>
        <x-platform.button variant="secondary" icon="palette" :href="route('platform.tenants.branding.edit', $tenant)">Logo e cor</x-platform.button>
        <x-platform.button variant="secondary" icon="external" :href="$url" target="_blank" rel="noopener">Abrir painel</x-platform.button>
    </x-slot:actions>

    {{-- Resumo do cliente --}}
    <div class="mb-6 flex flex-wrap items-center gap-4 rounded-2xl border border-stone-200/80 bg-white p-5 shadow-[0_1px_2px_rgba(16,24,40,.04)]">
        <x-tenant-logo :tenant="$tenant" size="h-14 w-14" class="ring-1 ring-stone-200" />
        <div class="min-w-0 flex-1">
            <p class="flex flex-wrap items-center gap-2 text-lg font-semibold text-stone-900">{{ $tenant->name }} <x-platform.tenant-status :status="$tenant->status" /></p>
            <a class="mt-0.5 inline-flex items-center gap-1 break-all text-sm text-brand-700 hover:underline" href="{{ $url }}">{{ $url }}</a>
        </div>
        <dl class="flex gap-6 text-sm">
            <div><dt class="text-stone-500">Módulos</dt><dd class="font-semibold text-stone-900">{{ count($enabled['modules']) }}</dd></div>
            <div><dt class="text-stone-500">Pessoas</dt><dd class="font-semibold text-stone-900">{{ count($members) }}</dd></div>
            <div><dt class="text-stone-500">Cadastro</dt><dd class="font-semibold text-stone-900">{{ \App\Shared\Support\LocalTime::format($tenant->created_at, 'd/m/Y') }}</dd></div>
        </dl>
    </div>

    {{-- Índice da página --}}
    <nav aria-label="Seções do cliente" class="mb-6 flex flex-wrap gap-2 text-sm">
        @foreach (['modulos' => 'Módulos', 'pessoas' => 'Pessoas', 'convites' => 'Convites', 'situacao' => $tenant->status === 'active' ? 'Suspender' : 'Reativar'] as $ancora => $rotulo)
            <a href="#{{ $ancora }}" class="rounded-full border border-stone-200 bg-white px-3 py-1 text-stone-600 shadow-sm transition hover:border-brand-600/40 hover:text-brand-700">{{ $rotulo }}</a>
        @endforeach
    </nav>

    <div class="space-y-6">
        <x-platform.panel id="modulos" title="Módulos e funcionalidades" description="O que a clínica pode usar. Desligar bloqueia o acesso e não apaga dados.">
            <form method="POST" action="{{ route('platform.tenants.entitlements', $tenant) }}">
                @csrf @method('PUT')
                <x-entitlement-fields :modules="$modules" :enabled-modules="$enabled['modules']" :enabled-features="$enabled['features']" />
                <x-platform.button class="mt-4">Salvar</x-platform.button>
            </form>
            @php($configuraveis = collect($enabled['modules'])->flatMap(fn (string $slug): array => array_map(fn (string $nome): array => ['rota' => "platform.modules.{$nome}.settings", 'rotulo' => $modules[$slug]->sections()[$nome]['name']], array_keys($modules[$slug]->sections())))->filter(fn (array $c): bool => Route::has($c['rota']))->values()->all())
            @if ($configuraveis !== [])
                <div class="mt-5 border-t border-stone-100 pt-4">
                    <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-stone-500">Configurações dos módulos</p>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($configuraveis as $config)
                            <x-platform.button variant="secondary" icon="sliders" :href="route($config['rota'], $tenant)">Configurar {{ $config['rotulo'] }}</x-platform.button>
                        @endforeach
                    </div>
                </div>
            @endif
        </x-platform.panel>

        <x-platform.panel id="pessoas" title="Pessoas com acesso" description="Quem entra no painel da clínica. O selo Suporte MedSales marca o acesso de Super Adm da equipe da plataforma." flush>
            @if ($members->isEmpty())
                <x-platform.empty icon="users">Ninguém aceitou convite ainda.</x-platform.empty>
            @else
                <x-platform.table>
                    <thead><tr><th>Nome</th><th>E-mail</th><th>Papel</th><th>Vínculo</th><th><span class="sr-only">Ações</span></th></tr></thead>
                    <tbody>
                        @foreach ($members as $member)
                            <tr>
                                <td class="font-medium text-stone-900">{{ $member->user->name }}@if ($member->support) <x-platform.status tone="warning">Suporte MedSales</x-platform.status>@endif</td>
                                <td class="text-stone-600">{{ $member->user->email ?? 'login próprio' }}</td>
                                <td class="text-stone-600">{{ $member->roles->pluck('name')->join(', ') ?: '—' }}</td>
                                <td><x-platform.status :tone="['active' => 'success', 'suspended' => 'danger', 'invited' => 'warning', 'removed' => 'neutral'][$member->status] ?? 'neutral'">{{ ['active' => 'ativo', 'suspended' => 'suspenso', 'invited' => 'convidado', 'removed' => 'removido'][$member->status] ?? $member->status }}</x-platform.status></td>
                                <td class="text-right">
                                    @if ($member->support && $member->status !== 'removed')
                                        <form method="POST" action="{{ route('platform.tenants.support.revoke', [$tenant, $member->public_id]) }}">
                                            @csrf @method('DELETE')
                                            <x-platform.button variant="ghost" icon="x" class="text-red-700 hover:text-red-800">Remover acesso de suporte</x-platform.button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </x-platform.table>
            @endif
        </x-platform.panel>

        <x-platform.panel id="convites" title="Convites de responsável" description="Reenviar cancela o convite anterior.">
            <ul class="mb-5 divide-y divide-stone-100 rounded-xl border border-stone-100 text-sm">
                @forelse ($invitations as $invitation)
                    <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5">
                        <span class="flex items-center gap-2 text-stone-700"><x-icon name="mail" class="h-4 w-4 text-stone-400" />{{ $invitation->email }}</span>
                        <x-platform.status>{{ $invitation->statusLabel() }}</x-platform.status>
                    </li>
                @empty
                    <li class="px-4 py-3 text-stone-500">Nenhum convite.</li>
                @endforelse
            </ul>
            <form method="POST" action="{{ route('platform.tenants.invite', $tenant) }}" class="flex max-w-xl flex-wrap items-end gap-3">
                @csrf
                <div class="grow"><x-field name="email" label="Convidar ou reenviar para" type="email" required /></div>
                <x-platform.button icon="mail">Enviar convite</x-platform.button>
            </form>
        </x-platform.panel>

        <x-platform.panel id="situacao" :title="$tenant->status === 'active' ? 'Suspender cliente' : 'Reativar cliente'"
            :description="$tenant->status === 'active' ? 'A clínica perde o acesso na hora; os dados ficam guardados.' : 'A clínica volta a entrar no painel.'">
            <form method="POST" action="{{ route('platform.tenants.status', $tenant) }}" class="flex max-w-xl flex-wrap items-end gap-3">
                @csrf @method('PUT')
                <input type="hidden" name="status" value="{{ $tenant->status === 'active' ? 'suspended' : 'active' }}">
                <div class="grow"><x-field name="reason" label="Motivo" required maxlength="255" /></div>
                <x-platform.button :variant="$tenant->status === 'active' ? 'danger' : 'primary'" icon="power">{{ $tenant->status === 'active' ? 'Suspender acesso' : 'Reativar acesso' }}</x-platform.button>
            </form>
        </x-platform.panel>
    </div>
</x-layouts.platform>
