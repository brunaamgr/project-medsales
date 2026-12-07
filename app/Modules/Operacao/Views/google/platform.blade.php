<x-layouts.platform :title="'Agenda do Google · '.$tenant->name" subtitle="Configuração do módulo para este cliente."
    :breadcrumbs="['Clientes' => route('platform.tenants.index'), $tenant->name => route('platform.tenants.show', $tenant)]">

    <div class="grid max-w-3xl gap-6">
        <x-platform.panel title="Script do Google da clínica">
            <p class="mb-4 text-sm text-stone-600">
                Cada consulta nova vira evento na agenda do Google da clínica, com convite para os e-mails da aba
                <strong>Agenda</strong> (engrenagem do painel). Consulta apagada sai da agenda. Sem endereço ou sem e-mails, nada é enviado.
                O título do evento leva o nome da paciente.
            </p>
            <form method="POST" action="{{ route('platform.modules.operacao.google.update', $tenant) }}" class="grid gap-4">
                @csrf
                @method('PUT')
                <x-field name="url" label="Endereço do script (termina em /exec)" :value="$url" placeholder="https://script.google.com/macros/s/.../exec" />
                <x-field name="token" type="password" label="{{ $temChave ? 'Chave (deixe em branco para manter a atual)' : 'Chave' }}" autocomplete="off" />
                <div class="flex flex-wrap gap-3">
                    <x-platform.button>Salvar</x-platform.button>
                    @if ($url)
                        <x-platform.button variant="secondary" icon="power" name="remover" value="1">Desligar</x-platform.button>
                    @endif
                </div>
            </form>
        </x-platform.panel>

        <x-platform.panel title="Envios">
            @if ($pendentes === 0)
                <p class="flex items-center gap-2 text-sm text-stone-600"><x-icon name="check-circle" class="h-4 w-4 text-emerald-600" />Nenhum envio pendente.</p>
            @else
                <p class="flex items-center gap-2 text-sm text-amber-800"><x-icon name="clock" class="h-4 w-4" />{{ $pendentes }} envio(s) pendente(s). O sistema tenta de novo a cada 5 minutos.</p>
                @if ($erro)
                    <p class="mt-1 text-sm text-stone-500">Último erro: {{ $erro }}</p>
                @endif
            @endif
        </x-platform.panel>
    </div>
</x-layouts.platform>
