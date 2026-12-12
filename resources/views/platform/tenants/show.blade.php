<x-layouts.platform :title="$tenant->name" :header="false">
    {{-- PL02: ficha do cliente no visual da prévia: faixa na cor do cliente, identidade e abas. --}}
    @php($endereco = $tenant->subdomain.'.'.config('tenancy.base_domain'))
    <x-platform.capa :tenant="$tenant" class="h-24 rounded-[14px]">
        <x-platform.button variant="secondary" size="sm" icon="chevron-right" :href="route('platform.tenants.index')" class="absolute left-4 top-4 [&>svg]:rotate-180">Clientes</x-platform.button>
        <x-platform.button variant="secondary" size="sm" icon="palette" :href="route('platform.tenants.branding.edit', $tenant)" class="absolute right-4 top-4">Logo e cor</x-platform.button>
    </x-platform.capa>

    <div class="relative z-10 -mt-9 mb-5 flex flex-wrap items-end gap-4 px-2 sm:px-6">
        <x-tenant-logo :tenant="$tenant" size="h-[72px] w-[72px]" class="rounded-[18px]! border-4 border-fundo text-2xl" />
        <div class="min-w-0 flex-1 pt-10">
            <h1 class="text-2xl font-bold leading-tight tracking-[-0.6px]">{{ $tenant->name }}</h1>
            <div class="mt-1.5 flex flex-wrap gap-2">
                <a href="{{ $url }}" class="rounded-full border border-linha bg-white px-2.5 py-1 text-xs font-medium text-suave hover:text-terra">{{ $endereco }}</a>
                <x-platform.tenant-status :status="$tenant->status" />
                <span class="rounded-full border border-linha bg-white px-2.5 py-1 text-xs font-medium text-suave">Desde {{ \App\Shared\Support\LocalTime::format($tenant->created_at, 'd/m/Y') }}</span>
            </div>
        </div>
        <x-platform.button icon="external" :href="$url" target="_blank" rel="noopener">Abrir painel</x-platform.button>
    </div>

    @if ($errors->any())
        <x-alert tone="error" class="mb-4">{{ $errors->first() }}</x-alert>
    @endif

    {{-- Aba que abre: a do erro de formulário, se houver; senão Módulos (o endereço com #aba também vale). --}}
    @php($abaInicial = $errors->has('email') ? 'convites' : ($errors->has('reason') ? 'configuracoes' : (in_array(session('aba'), ['pessoas', 'convites', 'configuracoes'], true) ? session('aba') : 'modulos')))
    <div x-data="abasCliente" data-inicial="{{ $abaInicial }}">
        <div role="tablist" aria-label="Seções do cliente" class="mb-5 flex gap-5 overflow-x-auto overflow-y-hidden border-b border-linha">
            @foreach (['modulos' => 'Módulos', 'pessoas' => 'Pessoas', 'convites' => 'Convites', 'configuracoes' => 'Configurações'] as $aba => $rotulo)
                <button type="button" role="tab" id="aba-{{ $aba }}" aria-controls="{{ $aba }}" data-aba="{{ $aba }}" x-on:click="ir" aria-selected="{{ $aba === $abaInicial ? 'true' : 'false' }}"
                    class="-mb-px whitespace-nowrap border-b-2 border-transparent py-2.5 text-[13px] font-medium text-suave transition hover:text-tinta aria-selected:border-tinta aria-selected:font-semibold aria-selected:text-tinta">
                    {{ $rotulo }}@if ($aba === 'pessoas') <span class="ml-0.5 rounded-md bg-[#f3f1ef] px-1.5 text-[11px] font-semibold">{{ $members->where('support', false)->count() }}</span>@endif
                </button>
            @endforeach
        </div>

        {{-- Módulos --}}
        <section id="modulos" role="tabpanel" aria-labelledby="aba-modulos" data-painel="modulos" @if ($abaInicial !== 'modulos') hidden @endif>
            <form method="POST" action="{{ route('platform.tenants.entitlements', $tenant) }}" x-data="previaCliente" x-on:change="atualizar" class="grid items-start gap-[22px] xl:grid-cols-[1fr_300px]">
                @csrf @method('PUT')
                <div class="min-w-0">
                    @php($negocio = array_diff(array_keys($modules), [\App\Core\Modules\ModuleRegistry::CORE]))
                    @php($ligados = count(array_intersect($enabled['modules'], $negocio)))
                    @php($totalNegocio = count($negocio))
                    <div class="mb-4 flex flex-wrap items-center gap-4 rounded-[14px] border border-linha bg-white px-5 py-4">
                        <x-platform.anel :value="$ligados" :total="$totalNegocio" />
                        <div class="min-w-0 flex-1">
                            <h2 class="text-[14.5px] font-bold">{{ $ligados }} de {{ $totalNegocio }} módulos ligados</h2>
                            <p class="text-[12.5px] text-suave">{{ count($enabled['features']) }} {{ count($enabled['features']) === 1 ? 'funcionalidade liberada' : 'funcionalidades liberadas' }}. Desligar bloqueia o acesso e não apaga dados.</p>
                        </div>
                        <x-platform.button icon="check-circle">Salvar</x-platform.button>
                    </div>

                    <x-entitlement-fields :modules="$modules" :enabled-modules="$enabled['modules']" :enabled-features="$enabled['features']" />

                    @php($configuraveis = collect($enabled['modules'])->flatMap(fn (string $slug): array => array_map(fn (string $nome): array => ['rota' => "platform.modules.{$nome}.settings", 'rotulo' => $modules[$slug]->sections()[$nome]['name']], array_keys($modules[$slug]->sections())))->filter(fn (array $c): bool => Route::has($c['rota']))->values()->all())
                    @if ($configuraveis !== [])
                        <div class="mt-5 rounded-[14px] border border-linha bg-white px-5 py-4">
                            <p class="mb-2 text-[11px] font-semibold uppercase tracking-[.8px] text-suave">Configurações dos módulos</p>
                            <div class="flex flex-wrap gap-2">
                                @foreach ($configuraveis as $config)
                                    <x-platform.button variant="secondary" icon="sliders" :href="route($config['rota'], $tenant)">Configurar {{ $config['rotulo'] }}</x-platform.button>
                                @endforeach
                            </div>
                        </div>
                    @endif
                    <x-platform.button icon="check-circle" class="mt-4">Salvar</x-platform.button>
                </div>

                {{-- Prévia: lê as chaves e caixas deste formulário, sem ir ao servidor. --}}
                <aside class="rounded-[14px] border border-linha bg-white p-[18px] xl:sticky xl:top-5" aria-labelledby="previa-titulo">
                    <h2 id="previa-titulo" class="flex items-center gap-2 text-sm font-bold"><x-icon name="search" class="h-4 w-4" />Como o cliente vê</h2>
                    <p class="mb-3.5 mt-0.5 text-xs text-suave">Muda na hora em que você liga ou desliga algo. Só vale depois de salvar.</p>
                    <div class="overflow-hidden rounded-2xl border border-linha bg-[#faf9f8]">
                        <div class="flex items-center gap-1.5 border-b border-linha bg-white px-3 py-2.5">
                            <i class="h-2 w-2 rounded-full bg-[#e2ded9]"></i><i class="h-2 w-2 rounded-full bg-[#e2ded9]"></i><i class="h-2 w-2 rounded-full bg-[#e2ded9]"></i>
                            <span class="ml-2 truncate text-[10.5px] text-suave">{{ $endereco }}</span>
                        </div>
                        <div class="flex min-h-[220px] flex-col gap-1 p-3">
                            <div class="mb-2 flex items-center gap-2 text-[12.5px] font-bold">
                                <x-tenant-logo :tenant="$tenant" size="h-[26px] w-[26px]" class="text-[10px]" />{{ \App\Core\Tenancy\Branding::of($tenant)->shortName }}
                            </div>
                            <div x-ref="menu" aria-live="polite"></div>
                        </div>
                    </div>
                </aside>
            </form>
        </section>

        {{-- Pessoas --}}
        <section id="pessoas" role="tabpanel" aria-labelledby="aba-pessoas" data-painel="pessoas" @if ($abaInicial !== 'pessoas') hidden @endif>
            <x-platform.panel title="Pessoas com acesso" description="Quem entra no painel da clínica. O selo Suporte MedSales marca o acesso de Super Adm da equipe da plataforma. Perfis e equipe são cuidados dentro do painel da clínica." flush>
                @if ($members->isEmpty())
                    <x-platform.empty icon="users">Ninguém aceitou convite ainda.</x-platform.empty>
                @else
                    <x-platform.table>
                        <thead><tr><th>Nome</th><th class="hidden md:table-cell">E-mail</th><th>Perfil</th><th>Vínculo</th><th><span class="sr-only">Ações</span></th></tr></thead>
                        <tbody>
                            @foreach ($members as $member)
                                @php($ini = collect(preg_split('/\s+/', trim($member->user->name)) ?: [])->filter()->take(2)->map(fn (string $p): string => mb_strtoupper(mb_substr($p, 0, 1)))->join(''))
                                <tr>
                                    <td>
                                        <span class="flex items-center gap-3">
                                            <span aria-hidden="true" class="flex h-8 w-8 shrink-0 items-center justify-center rounded-[10px] bg-terra-cl text-[11px] font-bold text-white">{{ $ini }}</span>
                                            <span class="min-w-0"><b class="block font-semibold">{{ $member->user->name }}</b>@if ($member->support)<x-platform.status tone="warning">Suporte MedSales</x-platform.status>@endif</span>
                                        </span>
                                    </td>
                                    <td class="hidden text-suave md:table-cell">{{ $member->user->email ?? 'login próprio' }}</td>
                                    <td><span class="rounded-full bg-[#f4f2f0] px-2.5 py-1 text-[11.5px] font-semibold">{{ $member->roles->pluck('name')->join(', ') ?: '—' }}</span></td>
                                    <td><x-platform.status :tone="['active' => 'success', 'suspended' => 'danger', 'invited' => 'warning', 'removed' => 'neutral'][$member->status] ?? 'neutral'">{{ ['active' => 'ativo', 'suspended' => 'suspenso', 'invited' => 'convidado', 'removed' => 'removido'][$member->status] ?? $member->status }}</x-platform.status></td>
                                    <td class="text-right">
                                        @if ($member->support && $member->status !== 'removed')
                                            <form method="POST" action="{{ route('platform.tenants.support.revoke', [$tenant, $member->public_id]) }}">
                                                @csrf @method('DELETE')
                                                <x-platform.button variant="ghost" size="sm" icon="x" class="text-[#b8443c]!">Remover acesso de suporte</x-platform.button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </x-platform.table>
                @endif
            </x-platform.panel>
        </section>

        {{-- Convites --}}
        <section id="convites" role="tabpanel" aria-labelledby="aba-convites" data-painel="convites" @if ($abaInicial !== 'convites') hidden @endif>
            <x-platform.panel title="Convites de responsável" description="Reenviar cancela o convite anterior.">
                <ul class="mb-5 divide-y divide-linha rounded-xl border border-linha text-sm">
                    @forelse ($invitations as $invitation)
                        <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5">
                            <span class="flex items-center gap-2"><x-icon name="mail" class="h-4 w-4 text-suave" />{{ $invitation->email }}</span>
                            <x-platform.status :tone="['pendente' => 'warning', 'aceito' => 'success'][$invitation->statusLabel()] ?? 'neutral'">{{ $invitation->statusLabel() }}</x-platform.status>
                        </li>
                    @empty
                        <li class="px-4 py-3 text-suave">Nenhum convite.</li>
                    @endforelse
                </ul>
                <form method="POST" action="{{ route('platform.tenants.invite', $tenant) }}" class="flex max-w-xl flex-wrap items-end gap-3">
                    @csrf
                    <div class="grow"><x-field name="email" label="Convidar ou reenviar para" type="email" required /></div>
                    <x-platform.button icon="mail">Enviar convite</x-platform.button>
                </form>
            </x-platform.panel>
        </section>

        {{-- Configurações --}}
        <section id="configuracoes" role="tabpanel" aria-labelledby="aba-configuracoes" data-painel="configuracoes" @if ($abaInicial !== 'configuracoes') hidden @endif class="space-y-5">
            <x-platform.panel title="Dados do cliente">
                <dl class="grid gap-4 text-sm sm:grid-cols-2">
                    <div><dt class="text-xs font-semibold text-suave">Nome do cliente</dt><dd class="mt-1 font-medium">{{ $tenant->name }}</dd></div>
                    <div>
                        <dt class="text-xs font-semibold text-suave">Endereço do painel</dt>
                        <dd class="mt-1 flex overflow-hidden rounded-xl border border-linha"><span class="flex-1 px-3 py-2 font-medium">{{ $tenant->subdomain }}</span><span class="border-l border-linha bg-[#faf9f8] px-3 py-2 text-suave">.{{ config('tenancy.base_domain') }}</span></dd>
                        <p class="mt-1 text-xs text-suave">O endereço não muda depois do cadastro.</p>
                    </div>
                </dl>
            </x-platform.panel>

            <x-platform.panel title="Marca no painel do cliente" description="Logo, nome curto e cor principal que a clínica vê.">
                <div class="flex flex-wrap items-center gap-4">
                    <x-tenant-logo :tenant="$tenant" size="h-12 w-12" />
                    <span class="flex-1 text-sm">{{ \App\Core\Tenancy\Branding::of($tenant)->shortName }}</span>
                    <x-platform.button variant="secondary" icon="palette" :href="route('platform.tenants.branding.edit', $tenant)">Alterar logo e cor</x-platform.button>
                </div>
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
        </section>
    </div>
</x-layouts.platform>
