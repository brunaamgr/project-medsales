<form method="POST" action="{{ $action }}" enctype="multipart/form-data" class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
    @csrf @method('PUT')
    <x-card title="Identidade visual">
        <div class="grid gap-4 md:grid-cols-2">
            <div>
                <label for="color" class="mb-1 block text-sm font-medium">Cor principal</label>
                <div class="flex gap-2" x-data="corMarca">
                    <input type="color" value="{{ old('color', $branding->chosenColor) }}" aria-label="Escolher cor" x-ref="seletor" @input="doSeletor" class="h-10 w-14 rounded-md border border-stone-300 bg-white">
                    <input id="color" name="color" value="{{ old('color', $branding->chosenColor) }}" required maxlength="7" x-ref="texto" @input="doTexto" class="w-full rounded-md border border-stone-300 bg-white px-3 py-2 text-sm">
                </div>
                @error('color')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                @if ($branding->adjusted())
                    <p class="mt-1 text-sm text-stone-600">Nos botões usamos {{ $branding->primary() }}, um pouco mais escuro, para o texto ficar legível.</p>
                @endif
            </div>
            <x-field name="short_name" label="Nome curto (menu e celular)" :value="$branding->shortName === $tenant->name ? '' : $branding->shortName" maxlength="40" :placeholder="$tenant->name" />
            <div class="md:col-span-2">
                <label for="logo" class="mb-1 block text-sm font-medium">Logo</label>
                <input id="logo" name="logo" type="file" accept="image/png,image/jpeg,image/webp" class="block w-full text-sm">
                <p class="mt-1 text-sm text-stone-600">PNG, JPG ou WebP, até 1 MB. Fundo transparente fica melhor. Será redimensionado para no máximo 512 pixels.</p>
                @error('logo')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                @if ($branding->logoPath)
                    <label class="mt-2 flex items-center gap-2 text-sm"><input type="checkbox" name="remove_logo" value="1"> Remover o logo atual</label>
                @endif
            </div>
        </div>
        <x-button class="mt-4">Salvar identidade</x-button>
    </x-card>

    <section aria-labelledby="titulo-previa-marca" class="rounded-lg border border-stone-200 bg-white p-4">
        <h2 id="titulo-previa-marca" class="mb-3 text-base font-semibold">Como fica</h2>
        <div class="overflow-hidden rounded-md border border-stone-200">
            <div class="flex items-center gap-3 bg-brand-900 p-4 text-white">
                @if ($branding->logoPath)
                    <img src="{{ $logoUrl }}?v={{ $branding->version }}" alt="" class="h-10 w-10 rounded-md bg-white object-contain p-1">
                @endif
                <span class="font-semibold">{{ $branding->shortName }}</span>
            </div>
            <div class="p-4">
                <span class="inline-block rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white">Botão</span>
            </div>
        </div>
        <p class="mt-2 text-xs text-stone-600">Atualiza depois de salvar.</p>
    </section>
</form>
