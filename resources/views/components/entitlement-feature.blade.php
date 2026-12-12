@props(['module', 'feature', 'meta', 'enabledFeatures' => [], 'grouped' => false])
{{-- Uma funcionalidade na liberação do cliente (plataforma). PL02: linha com ponto, nome e "Desligado" quando desmarcada.
     Dentro de um grupo, o nome sai sem o sufixo da linha. --}}
@php($nome = fn (string $name): string => $grouped ? \Illuminate\Support\Str::before($name, ' · ') : $name)
<label class="group/sub flex cursor-pointer items-start gap-2.5 border-b border-[#f1efec] px-1.5 py-2 text-[13px] last:border-b-0 hover:bg-[#faf9f8] has-disabled:cursor-not-allowed">
    <input type="checkbox" class="mt-0.5 h-4 w-4 shrink-0 rounded" name="features[]" value="{{ $feature }}" data-nome="{{ $nome($meta['name']) }}" @if ($grouped) data-grupo-item @endif @checked(in_array($feature, $enabledFeatures, true)) @disabled(! $meta['available'])>
    <span @class(['min-w-0 flex-1', 'text-stone-400' => ! $meta['available'], 'text-tinta' => $meta['available']])>
        {{ $nome($meta['name']) }}{{ $meta['available'] ? '' : ' (em breve)' }}
        {{-- No grupo, a base da linha vale para todos e é dita uma vez no topo. --}}
        @if ($meta['requires'] && ! ($grouped && $module->features[$meta['requires']]['requires'] === null))
            <span class="block text-xs text-suave">Requer {{ $nome($module->features[$meta['requires']]['name']) }}</span>
        @endif
        {{-- ADR 0019: o que exige de outro módulo (ex.: o Acompanhamento exige a Operação · Mychelle). --}}
        @if ($meta['needs'] !== [])
            <span class="block text-xs text-amber-800">Requer {{ implode(' e ', array_map(fn (string $f): string => app(\App\Core\Modules\ModuleRegistry::class)->featureLabel($f), $meta['needs'])) }}</span>
        @endif
    </span>
    @if ($meta['available'])<span aria-hidden="true" class="shrink-0 text-[11.5px] font-medium text-[#a9a49e] group-has-checked/sub:hidden">Desligado</span>@endif
</label>
