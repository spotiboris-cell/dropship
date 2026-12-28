{{-- Tačka u boji i tekst. Primjer: <x-admin::status tone="success">Povezano</x-admin::status>. tone: success, warning, danger, info ili neutral; busy dok nešto traje. --}}
@props(['tone' => 'neutral', 'busy' => false])
<span {{ $attributes->class('adm-status')->merge(['data-tone' => $tone, 'data-busy' => $busy ?: null]) }}>{{ $slot }}</span>
