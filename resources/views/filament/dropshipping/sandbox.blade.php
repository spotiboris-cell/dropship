@if (\App\Services\Dropshipping\Settings::get('sandbox'))
    <x-admin::bar style="margin-bottom:0"><x-admin::bar-item label="Način rada"><x-admin::status tone="warning">Probni način: dobavljač ne šalje robu</x-admin::status></x-admin::bar-item>
        <x-slot:actions><x-filament::button tag="a" size="sm" color="gray" :href="\App\Filament\Dropshipping\Pages\AgentSettings::getUrl()">Postavke</x-filament::button></x-slot:actions></x-admin::bar>
@endif
