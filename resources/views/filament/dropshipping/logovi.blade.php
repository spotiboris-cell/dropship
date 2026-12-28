<x-admin::bar>
    @forelse ($week as $type => $row)
        <x-admin::bar-item :label="(\App\Models\Dropshipping\SupplierSyncLog::TYPES[$type] ?? $type).', 7 dana'">@if ($row['errors'])<x-admin::status tone="danger">Greške: {{ $row['errors'] }} od {{ $row['total'] }}</x-admin::status>@else {{ $row['total'] }}, bez grešaka @endif</x-admin::bar-item>
    @empty
        <x-admin::bar-item label="Zadnjih 7 dana">Nema događaja</x-admin::bar-item>
    @endforelse
</x-admin::bar>
<x-filament::tabs label="Vrsta zapisa">
    <x-filament::tabs.item :active="$this->prikaz === 'dogadaji'" wire:click="show('dogadaji')">Rad agenta</x-filament::tabs.item>
    <x-filament::tabs.item :active="$this->prikaz === 'administratori'" wire:click="show('administratori')">Radnje administratora</x-filament::tabs.item>
</x-filament::tabs>
