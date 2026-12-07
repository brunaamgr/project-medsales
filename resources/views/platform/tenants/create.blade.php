<x-layouts.platform title="Novo cliente" subtitle="Cadastre a clínica, escolha os módulos e envie o convite para a pessoa responsável." :breadcrumbs="['Clientes' => route('platform.tenants.index')]">
    <form method="POST" action="{{ route('platform.tenants.store') }}" class="space-y-6">
        @csrf
        <x-platform.panel title="Dados do cliente" description="O subdomínio vira o endereço da clínica e não muda depois.">
            <div class="grid gap-4 md:grid-cols-2">
                <x-field name="name" label="Nome" required />
                <x-field name="owner_email" label="E-mail da pessoa responsável" type="email" required />
                <div x-data="subdomain" data-url="{{ route('platform.tenants.availability') }}">
                    <x-field name="subdomain" label="Subdomínio" required autocomplete="off" x-on:input.debounce.400ms="check" />
                    <p class="mt-1 text-sm text-stone-500">Endereço: <em>subdomínio</em>.{{ $baseDomain }}. <span x-text="message" aria-live="polite" class="font-medium text-stone-700"></span></p>
                </div>
            </div>
        </x-platform.panel>
        <x-platform.panel title="Módulos e funcionalidades" description="O que a clínica vai usar. Dá para mudar depois na página do cliente.">
            <x-entitlement-fields :modules="$modules" :enabled-modules="old('modules', [])" :enabled-features="old('features', collect($modules)->flatMap(fn ($m) => array_keys(array_filter($m->features, fn ($f) => $f['default'])))->all())" />
        </x-platform.panel>
        <div class="flex flex-wrap items-center gap-3">
            <x-platform.button icon="mail">Cadastrar e enviar convite</x-platform.button>
            <x-platform.button variant="ghost" :href="route('platform.tenants.index')">Cancelar</x-platform.button>
        </div>
    </form>
</x-layouts.platform>
