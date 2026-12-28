@php use App\Support\Text; $request = $part->supplierOrder; @endphp
<div style="display:grid;gap:1.25rem">
    <x-admin::status :tone="['success' => 'success', 'danger' => 'danger', 'warning' => 'warning', 'info' => 'info'][$part->status->getColor()] ?? 'neutral'">{{ $part->status->getLabel() }}</x-admin::status>
    @if ($part->problem)<p role="alert" style="color:var(--danger-600);overflow-wrap:anywhere">{{ $part->problem }}</p>@endif
    <div>@foreach ($part->lines as $line)<div class="adm-row" style="justify-content:space-between;padding:.5rem 0;border-bottom:1px solid var(--adm-line)"><span style="min-width:0;overflow-wrap:anywhere">{{ $line['quantity'] }} × {{ $line['name'] }}<br><span class="adm-muted">{{ $line['sku'] }}</span></span><strong>{{ Text::km($line['revenue']) }}</strong></div>@endforeach</div>
    <dl style="display:grid;grid-template-columns:repeat(auto-fit,minmax(10rem,1fr));gap:.9rem">
        @foreach (array_filter([
            'Kupac' => $part->order->name.', '.$part->order->address.', '.$part->order->postal_code.' '.$part->order->city,
            'Kupac platio' => $part->order->paid_at?->format('d. m. Y. H:i') ?? 'Ne',
            'Očekivani trošak' => Text::km($part->expected_cost), 'Stvarni trošak' => $part->actual_cost === null ? null : Text::km($part->actual_cost),
            'Broj zahtjeva' => $request?->request_number, 'Broj kod dobavljača' => $request?->supplier_order_id, 'Status kod dobavljača' => $request?->status, 'Dostava' => $request?->shipping_method,
            'Broj za praćenje' => $request?->tracking_number, 'Potvrđeno' => $request?->confirmed_at?->format('d. m. Y. H:i'), 'Poslano' => $request?->shipped_at?->format('d. m. Y. H:i'), 'Isporučeno' => $request?->delivered_at?->format('d. m. Y. H:i'),
            'Pokušaja' => $part->attempts ?: null, 'Sljedeći pokušaj' => $part->retry_at?->format('d. m. Y. H:i'),
        ]) as $name => $value)<div><dt class="adm-muted">{{ $name }}</dt><dd style="font-weight:500;overflow-wrap:anywhere">{{ $value }}</dd></div>@endforeach
    </dl>
    @if ($request?->tracking_url)<x-filament::link :href="$request->tracking_url" target="_blank" rel="noopener noreferrer">Prati pošiljku</x-filament::link>@endif
</div>
