<x-filament-panels::page>
    @includeWhen($top ?? null, $top ?? '')
    <form wire:submit="save">
        {{ $this->form }}
        <div style="margin-top:1rem"><x-filament::button type="submit" icon="lucide-save">Sačuvaj</x-filament::button></div>
    </form>
    @includeWhen($bottom ?? null, $bottom ?? '')
</x-filament-panels::page>
