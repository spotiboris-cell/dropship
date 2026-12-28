<x-filament-widgets::widget>
    <x-filament::section heading="Prije otvaranja trgovine" description="Ovi podaci još nisu upisani, a kupci ih vide na stranici i u narudžbi.">
        <p style="margin-bottom:.75rem">{{ implode(', ', $missing) }}</p>
        <x-filament::button tag="a" :href="$url">Upiši podatke</x-filament::button>
    </x-filament::section>
</x-filament-widgets::widget>
