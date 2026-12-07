@props(['module', 'feature', 'meta', 'enabledFeatures' => [], 'grouped' => false])
{{-- Uma funcionalidade na liberação do cliente (plataforma). Dentro de um grupo, o nome sai sem o sufixo da linha. --}}
@php($nome = fn (string $name): string => $grouped ? \Illuminate\Support\Str::before($name, ' · ') : $name)
<label class="flex items-start gap-2 text-stone-700">
    <input type="checkbox" class="mt-0.5 h-4 w-4 rounded accent-brand-600" name="features[]" value="{{ $feature }}" @if ($grouped) data-grupo-item @endif @checked(in_array($feature, $enabledFeatures, true)) @disabled(! $meta['available'])>
    <span @class(['text-stone-400' => ! $meta['available']])>
        {{ $nome($meta['name']) }}{{ $meta['available'] ? '' : ' (em breve)' }}
        {{-- No grupo, a base da linha vale para todos e é dita uma vez no topo. --}}
        @if ($meta['requires'] && ! ($grouped && $module->features[$meta['requires']]['requires'] === null))
            <span class="block text-xs text-stone-500">Requer {{ $nome($module->features[$meta['requires']]['name']) }}</span>
        @endif
        {{-- ADR 0019: o que exige de outro módulo (ex.: o Acompanhamento exige a Operação · Mychelle). --}}
        @if ($meta['needs'] !== [])
            <span class="block text-xs text-amber-800">Requer {{ implode(' e ', array_map(fn (string $f): string => app(\App\Core\Modules\ModuleRegistry::class)->featureLabel($f), $meta['needs'])) }}</span>
        @endif
    </span>
</label>
