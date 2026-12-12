<x-layouts.platform title="Novo cliente" subtitle="Cadastre a clínica, escolha os módulos e envie o convite para a pessoa responsável." :breadcrumbs="['Clientes' => route('platform.tenants.index')]">
    <form method="POST" action="{{ route('platform.tenants.store') }}" class="space-y-6">
        @csrf
        <x-platform.panel title="Dados do cliente" description="O endereço do painel não muda depois do cadastro.">
            <div class="grid gap-4 md:grid-cols-2">
                <div class="md:col-span-2"><x-field name="name" label="Nome do cliente" required placeholder="Ex.: nome da clínica ou do médico" /></div>
                {{-- PL02: endereço com o domínio fixo; tira acento, espaço e maiúscula enquanto digita. --}}
                <div x-data="subdomain" data-url="{{ route('platform.tenants.availability') }}">
                    <label for="subdomain" class="mb-1 block text-sm font-medium">Endereço do painel</label>
                    <div @class(['flex overflow-hidden rounded-[10px] border bg-white focus-within:border-terra-cl focus-within:ring-3 focus-within:ring-terra-bg', 'border-red-500' => $errors->has('subdomain'), 'border-linha' => ! $errors->has('subdomain')])>
                        <input id="subdomain" name="subdomain" value="{{ old('subdomain') }}" required autocomplete="off" spellcheck="false" placeholder="nomedocliente" x-on:input="limpar" x-on:input.debounce.400ms="check"
                            @error('subdomain') aria-invalid="true" aria-describedby="subdomain-erro" @enderror class="min-w-0 flex-1 border-0! px-3 py-2 text-sm shadow-none! outline-none">
                        <span class="flex select-none items-center border-l border-linha bg-[#faf9f8] px-3.5 text-sm text-suave">.{{ $baseDomain }}</span>
                    </div>
                    @error('subdomain')<p id="subdomain-erro" class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                    <p class="mt-1 text-sm text-suave"><span x-text="message" aria-live="polite" class="font-medium text-tinta"></span></p>
                </div>
                <x-field name="owner_email" label="E-mail da pessoa responsável" type="email" required placeholder="Ex.: contato@clinica.com.br" />
            </div>
        </x-platform.panel>
        <x-platform.panel title="Módulos e funcionalidades" description="O que a clínica vai usar. Dá para mudar depois na ficha do cliente.">
            <x-entitlement-fields :modules="$modules" :enabled-modules="old('modules', [])" :enabled-features="old('features', collect($modules)->flatMap(fn ($m) => array_keys(array_filter($m->features, fn ($f) => $f['default'])))->all())" />
        </x-platform.panel>
        <div class="rounded-[14px] border border-linha bg-white px-5 py-4 text-[12.5px] text-suave">
            A pessoa responsável recebe um convite por e-mail e entra como dona do painel. Os dados de cada cliente ficam separados: nenhum cliente vê os dados de outro.
        </div>
        <div class="flex flex-wrap items-center gap-3">
            <x-platform.button variant="terra" icon="mail">Cadastrar e enviar convite</x-platform.button>
            <x-platform.button variant="ghost" :href="route('platform.tenants.index')">Cancelar</x-platform.button>
        </div>
    </form>
</x-layouts.platform>
