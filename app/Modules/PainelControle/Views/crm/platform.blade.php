<x-layouts.platform :title="'Painel de Controle · '.$tenant->name" subtitle="Conexões do painel com o Kommo e o Google Ads."
    :breadcrumbs="['Clientes' => route('platform.tenants.index'), $tenant->name => route('platform.tenants.show', $tenant)]">

    <div class="grid max-w-3xl gap-6">
        <x-platform.panel title="Conta do Kommo">
            <p class="mb-4 text-sm text-stone-600">
                Com a conta ligada, o sistema lê os leads de hora em hora para a Análise CRM e para a Visão Geral.
                É só leitura: nada muda no Kommo. Nome e telefone dos leads não são guardados.
            </p>
            <form method="POST" action="{{ route('platform.modules.painelcontrole.kommo.update', $tenant) }}" class="grid gap-4">
                @csrf
                @method('PUT')
                <x-field name="conta" label="Conta (o começo do endereço, antes de .kommo.com)" :value="$conexao['conta']" placeholder="minhaclinica" />
                <x-field name="token" type="password" label="{{ $temToken ? 'Token de longa duração (deixe em branco para manter o atual)' : 'Token de longa duração' }}" autocomplete="off" />
                <x-field name="campo_agendamento" label="Código do campo Data do agendamento (opcional)" :value="$conexao['codigos']['campo_agendamento']" inputmode="numeric" />
                <x-field name="etapa_agendada" label="Código da etapa Consulta agendada (opcional)" :value="$conexao['codigos']['etapa_agendada']" inputmode="numeric" />
                <x-field name="campo_site" label="Código do campo Site? (opcional)" :value="$conexao['codigos']['campo_site']" inputmode="numeric" />
                <p class="text-sm text-stone-600">Sem os dois primeiros códigos, "Consultas agendadas" fica zerado na Análise CRM.</p>
                <div class="flex flex-wrap gap-3">
                    <x-platform.button>Salvar</x-platform.button>
                    @if ($conexao['conta'])
                        <x-platform.button variant="secondary" icon="power" name="remover" value="1">Desligar</x-platform.button>
                    @endif
                </div>
            </form>
        </x-platform.panel>

        <x-platform.panel title="Leitura do Kommo">
            @if ($leitura?->lido_em)
                <p class="flex items-center gap-2 text-sm text-stone-600"><x-icon name="check-circle" class="h-4 w-4 text-emerald-600" />{{ $leads }} lead(s), lidos em {{ $leitura->lido_em->timezone(config('app.display_timezone'))->format('d/m/Y H:i') }}.</p>
            @else
                <p class="flex items-center gap-2 text-sm text-stone-600"><x-icon name="clock" class="h-4 w-4" />Nenhuma leitura feita ainda.</p>
            @endif
            @if ($leitura?->erro)
                <p class="mt-2 text-sm text-amber-800">A última tentativa falhou: {{ $leitura->erro }}</p>
            @endif
        </x-platform.panel>

        <x-platform.panel title="Google Ads">
            <p class="mb-4 text-sm text-stone-600">
                O investimento, os cliques e os termos de pesquisa da Análise de Tráfego vêm da planilha que o script do Google Ads
                preenche todo dia. O sistema só lê a planilha, com uma conta de serviço do Google.
            </p>
            <form method="POST" action="{{ route('platform.modules.painelcontrole.google.update', $tenant) }}" class="grid gap-4">
                @csrf
                @method('PUT')
                <x-field name="planilha" label="Endereço da planilha" :value="$google?->planilha" placeholder="https://docs.google.com/spreadsheets/d/..." />
                <div>
                    <label for="conta_google" class="mb-1 block text-sm font-medium">{{ $google ? 'Chave da conta de serviço (deixe em branco para manter a atual)' : 'Chave da conta de serviço (conteúdo do arquivo JSON)' }}</label>
                    <textarea id="conta_google" name="conta_google" rows="4" autocomplete="off" spellcheck="false" @error('conta_google') aria-invalid="true" aria-describedby="conta_google-erro" @enderror @class(['w-full rounded-md border bg-white px-3 py-2 font-mono text-xs', 'border-red-500' => $errors->has('conta_google'), 'border-stone-300' => ! $errors->has('conta_google')])></textarea>
                    @error('conta_google')
                        <p id="conta_google-erro" class="mt-1 text-sm text-red-700">{{ $message }}</p>
                    @enderror
                </div>
                @if ($google)
                    <p class="text-sm text-stone-600">A planilha precisa estar compartilhada, como leitor, com <span class="break-all font-medium">{{ $google->email }}</span>.</p>
                @else
                    <p class="text-sm text-stone-600">Compartilhe a planilha, como leitor, com o e-mail que está no arquivo (client_email).</p>
                @endif
                <div class="flex flex-wrap gap-3">
                    <x-platform.button>Salvar e ler agora</x-platform.button>
                    @if ($google)
                        <x-platform.button variant="secondary" icon="power" name="remover" value="1">Desligar</x-platform.button>
                    @endif
                </div>
            </form>
            @if ($ads?->lido_em)
                <p class="mt-4 flex items-center gap-2 text-sm text-stone-600"><x-icon name="check-circle" class="h-4 w-4 text-emerald-600" />{{ count($ads->meses ?? []) }} mês(es), lidos em {{ $ads->lido_em->timezone(config('app.display_timezone'))->format('d/m/Y H:i') }}.</p>
            @endif
            @if ($ads?->erro)
                <p class="mt-2 text-sm text-amber-800">A última tentativa falhou: {{ $ads->erro }}</p>
            @endif
        </x-platform.panel>
    </div>
</x-layouts.platform>
