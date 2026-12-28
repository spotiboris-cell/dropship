{{-- Stanje agenta na vrhu glavne i agentove nadzorne ploče. --}}
@if (\App\Services\Dropshipping\Module::isReady() && auth()->user()?->isAdmin())
    @php
        $supplier = \App\Models\Dropshipping\Supplier::orderBy('id')->first();
        $isRunning = \App\Services\Dropshipping\Scheduler::isRunning();
        $synced = \App\Models\Dropshipping\SupplierProduct::max('synced_at');
        $failed = \App\Models\Dropshipping\DropshippingOrder::where('status', 'greska')->count();
        [$tone, $text] = match ($supplier?->status) { 'povezan' => ['success', 'Povezan'], 'greska' => ['danger', 'Greška u vezi'], default => ['neutral', 'Nije povezan'] };
    @endphp
    <x-admin::bar>
        <x-admin::bar-item label="Dropshipping Agent"><x-admin::status :tone="$isRunning ? 'success' : 'warning'">{{ $isRunning ? 'Radi' : 'Ne radi u pozadini' }}</x-admin::status></x-admin::bar-item>
        <x-admin::bar-item :label="$supplier?->name ?? 'Dobavljač'"><x-admin::status :tone="$tone">{{ $text }}</x-admin::status></x-admin::bar-item>
        <x-admin::bar-item label="Zadnja sinkronizacija">{{ $synced ? \Illuminate\Support\Carbon::parse($synced)->diffForHumans() : 'Još nije bilo' }}</x-admin::bar-item>
        @if ($failed)<x-admin::bar-item label="Narudžbe"><x-admin::status tone="danger">Treba pregled: {{ $failed }}</x-admin::status></x-admin::bar-item>@endif
        @unless (request()->routeIs('filament.admin.pages.agent') || ($isAgent ?? false))
            <x-slot:actions><x-filament::button tag="a" size="sm" color="gray" :href="\App\Filament\Dropshipping\Pages\AgentDashboard::getUrl()">Otvori agenta</x-filament::button></x-slot:actions>
        @endunless
    </x-admin::bar>
@endif
