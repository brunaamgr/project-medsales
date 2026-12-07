@props(['feature'])
@if (! $feature['available'])
    <x-platform.status>em breve</x-platform.status>
@else
    <x-platform.status tone="success">pronta</x-platform.status>
    @if ($feature['essential']) <x-platform.status>essencial</x-platform.status> @endif
@endif
