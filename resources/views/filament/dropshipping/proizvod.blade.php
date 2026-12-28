@php use App\Support\Text; use App\Models\Dropshipping\ProductSyncLog; @endphp
<div style="display:grid;gap:1.25rem">
    <div class="adm-row" style="align-items:flex-start;flex-wrap:wrap;gap:1rem">
        @foreach (array_slice($product->original_images ?? [], 0, 4) as $image)<img src="{{ $image }}" alt="" loading="lazy" referrerpolicy="no-referrer" style="width:6rem;height:6rem;object-fit:contain;border:1px solid var(--adm-line);border-radius:.6rem;background:#fff">@endforeach
    </div>
    @if ($blockers !== [] && ! $product->isPublished())
        <div><x-admin::status tone="warning">Prije objave</x-admin::status><ul style="margin-top:.4rem;padding-left:1.1rem;list-style:disc">@foreach (array_unique($blockers) as $reason)<li>{{ $reason }}</li>@endforeach</ul></div>
    @endif
    <dl style="display:grid;grid-template-columns:repeat(auto-fit,minmax(9rem,1fr));gap:.9rem">
        @foreach (['SKU' => $product->sku, 'Dobavljač' => $product->supplier->name, 'Skladište' => $product->ship_from ?? 'Nema', 'Dostava' => $product->shipping_cost === null ? 'Nije dostupna' : Text::km($product->shipping_cost).', '.$product->shipping_method, 'Rok dostave' => $product->delivery_days_max ? "$product->delivery_days_min do $product->delivery_days_max dana" : 'Nepoznat', 'Zadnja provjera' => $product->synced_at?->diffForHumans() ?? 'Čeka', 'Kategorija dobavljača' => $product->supplierCategory?->path ?? 'Nepoznata'] as $name => $value)
            <div><dt class="adm-muted">{{ $name }}</dt><dd style="font-weight:500;overflow-wrap:anywhere">{{ $value }}</dd></div>
        @endforeach
    </dl>
    <div style="overflow-x:auto">
        <table style="width:100%;border-collapse:collapse;font-size:.85rem">
            <thead><tr class="adm-muted" style="text-align:left">@foreach (['Varijanta', 'Zaliha', 'Trošak', 'Cijena', 'Zarada', 'Marža', 'Markup'] as $h)<th style="padding:.4rem .6rem .4rem 0;font-weight:500">{{ $h }}</th>@endforeach</tr></thead>
            <tbody>
                @foreach ($product->variants->where('is_active', true) as $variant)
                    <tr style="border-top:1px solid var(--adm-line)">
                        <td style="padding:.5rem .6rem .5rem 0">@if ($variant->product)<a href="{{ \App\Filament\Resources\Products\ProductResource::getUrl('edit', ['record' => $variant->product]) }}" style="text-decoration:underline">{{ $variant->label ?? $variant->sku }}</a>@else{{ $variant->label ?? $variant->sku }}@endif</td>
                        <td>{{ $variant->stock }}</td>
                        <td>{{ $variant->cost === null ? '—' : Text::km($variant->cost) }}</td><td><strong>{{ $variant->price === null ? '—' : Text::km($variant->price) }}</strong></td>
                        <td>{{ $variant->profit === null ? '—' : Text::km($variant->profit) }}</td><td>{{ $variant->margin === null ? '—' : number_format($variant->margin, 1, ',', '.').' %' }}</td>
                        <td>{{ (float) $variant->cost > 0 && $variant->profit !== null ? number_format($variant->profit / $variant->cost * 100, 1, ',', '.').' %' : '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <x-admin::compare label="Naziv" :original="$product->original_name" :optimized="$product->name" optimized-label="u webshopu" />
    <x-admin::compare label="Opis" :original="\App\Services\Dropshipping\AiOptimizer::plain($product->original_description)" :optimized="$product->description" optimized-label="u webshopu" />
    @if ($product->syncLogs->isNotEmpty())
        <div><strong>Zadnje promjene</strong>
            @foreach ($product->syncLogs as $log)<p class="adm-muted" style="margin-top:.35rem">{{ $log->created_at->format('d. m. H:i') }} · {{ ProductSyncLog::FIELDS[$log->field] ?? $log->field }}: {{ $log->old ?? '—' }} → {{ $log->new ?? '—' }}@if ($log->sku !== $product->sku) ({{ $log->sku }})@endif</p>@endforeach
        </div>
    @endif
</div>
