{{-- Ekran s jednom tablicom. $top i $form su dijelovi iznad nje. --}}
<x-filament-panels::page>
    @includeWhen($top ?? null, $top ?? '')
    @if ($hasForm ?? false)
        <form wire:submit="save">
            {{ $this->form }}
            <div style="margin-top:1rem"><x-filament::button type="submit" icon="lucide-save">Spremi</x-filament::button></div>
        </form>
    @endif
    <div class="adm-wide-table">{{ $this->table }}</div>
</x-filament-panels::page>
