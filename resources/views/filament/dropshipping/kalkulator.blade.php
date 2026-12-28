@php use App\Support\Text; @endphp
<x-filament::section heading="Kalkulator cijene" icon="lucide-calculator" description="Koliko bi koštao proizvod iz EU skladišta s globalnim pravilom. Dostava ovdje nije uključena.">
    <div class="adm-row" style="flex-wrap:wrap;align-items:flex-end;gap:1rem 2rem">
        <label style="flex:0 1 11rem"><span class="adm-muted">Nabavna cijena</span><x-filament::input.wrapper :suffix="Text::currency()"><x-filament::input type="text" inputmode="decimal" wire:model.live.debounce.400ms="testCost" /></x-filament::input.wrapper></label>
        @if ($calculation)
            <dl style="flex:1 1 24rem;display:grid;grid-template-columns:repeat(auto-fit,minmax(6.5rem,1fr));gap:.75rem 1.25rem">
                @foreach (['Prodajna cijena' => Text::km($calculation['price']), 'PDV' => Text::km($calculation['vat']), 'Naknade' => Text::km($calculation['payment']), 'Trošak' => Text::km($calculation['cost']), 'Zarada' => Text::km($calculation['profit']), 'Marža' => number_format($calculation['margin'], 1, ',', '.').' %', 'Markup' => number_format($calculation['markup'], 1, ',', '.').' %'] as $name => $value)
                    <div><dt class="adm-muted">{{ $name }}</dt><dd style="font-weight:600;white-space:nowrap{{ $loop->first ? ';font-size:1.35rem;line-height:1.2' : '' }}">{{ $value }}</dd></div>
                @endforeach
            </dl>
            @if ($calculation['problem'])<x-admin::status tone="warning">{{ $calculation['problem'] }}</x-admin::status>@endif
        @else
            <p class="adm-muted">{{ \App\Services\Dropshipping\ExchangeRate::rate() ? 'Upiši iznos veći od nule.' : 'Prvo upiši tečaj dolara u obrazac ispod.' }}</p>
        @endif
    </div>
</x-filament::section>
