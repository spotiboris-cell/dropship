<?php

namespace App\Services\Dropshipping;

use App\Enums\Dropshipping\SupplierProductStatus;
use App\Models\Dropshipping\AutomationRule;
use App\Models\Dropshipping\ProductSyncLog;
use App\Models\Dropshipping\Supplier;
use App\Models\Dropshipping\SupplierCategory;
use App\Models\Dropshipping\SupplierProduct;
use App\Models\Dropshipping\SupplierProductVariant;
use App\Services\Dropshipping\Suppliers\SupplierAdapter;
use App\Services\Dropshipping\Suppliers\SupplierException;
use App\Support\Text;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Upisuje proizvode dobavljača i održava ih točnim. Isti posao rade uvoz i sinkronizacija. */
class Catalog
{
    public function __construct(private PriceCalculator $prices, private Publisher $publisher) {}

    /**
     * Uvozi proizvod ili osvježava postojeći. Dva istovremena uvoza istog proizvoda ne prave duplikat.
     *
     * @param  bool  $euOnly  Nov proizvod bez zalihe u EU se ne upisuje, a "product" je tada null.
     * @return array{product: ?SupplierProduct, is_new: bool}
     */
    public function import(Supplier $supplier, SupplierAdapter $api, string $idOrSku, ?int $importId = null, bool $euOnly = false): array
    {
        $data = $api->product($idOrSku);

        return Cache::lock("dropshipping-proizvod-$supplier->id-{$data['id']}", 120)->block(60, function () use ($supplier, $api, $data, $importId, $euOnly) {
            // Dobavljač ponekad istom proizvodu dodijeli novi ID, a šifra ostane ista.
            $product = $supplier->products()->where('supplier_product_id', $data['id'])->first() ?? $supplier->products()->where('sku', $data['sku'])->first();

            if ($product) {
                $this->update($product, $data, $api);

                return ['product' => $product->refresh(), 'is_new' => false];
            }

            if ($data['name'] === '' || $data['variants'] === []) {
                throw new SupplierException("Proizvod {$data['sku']} nema naziv ili varijante s cijenom.");
            }

            if ($euOnly && ! $this->isInEu($data['variants'])) {
                return ['product' => null, 'is_new' => false];
            }

            $product = DB::transaction(function () use ($supplier, $data, $importId) {
                $product = $supplier->products()->create($this->original($supplier, $data) + ['supplier_import_id' => $importId, 'supplier_product_id' => $data['id'], 'sku' => $data['sku'], 'synced_at' => now()]);
                $product->update(['duplicate_of_id' => $this->duplicate($product)]);
                $this->variants($product, $data['variants'], isNew: true);

                return $product;
            });
            $this->shipping($product, $api, isExact: false);
            AutomationRule::isOn(AutomationRule::PRICING) ? $this->reprice($product) : $product->update(['needs_reprice' => true]);

            return ['product' => $product->refresh(), 'is_new' => true];
        });
    }

    /** Čita proizvod kod dobavljača i sve promjene prenosi u webshop. */
    public function sync(SupplierProduct $product, SupplierAdapter $api): void
    {
        Cache::lock("dropshipping-proizvod-$product->supplier_id-$product->supplier_product_id", 120)->block(60, function () use ($product, $api) {
            $product->refresh();

            try {
                $this->update($product, $api->product($product->supplier_product_id), $api);
            } catch (SupplierException $e) {
                if (! $e->isNotFound) {
                    throw $e;
                }

                $this->withdraw($product, 'Dobavljač više nema ovaj proizvod.');
            }
        });
    }

    /** Računa cijene svih varijanti i, ako je proizvod objavljen, prenosi ih u webshop. */
    public function reprice(SupplierProduct $product): void
    {
        $product->load(['variants.product', 'supplierCategory']);
        $problem = null;
        $isPriced = ExchangeRate::rate() !== null && $product->shipping_cost !== null;

        foreach ($product->variants as $variant) {
            if (! $isPriced) {
                break;
            }

            $purchase = round(ExchangeRate::toShop((float) $variant->cost_usd), 2);
            $result = $this->prices->price((float) $variant->cost_usd, (float) $product->shipping_cost, $product->ship_from, $this->prices->ruleFor($product, $purchase));
            $variant->update(['cost' => $result['cost'], 'price' => $result['price'], 'profit' => $result['profit'], 'margin' => $result['margin']]);
            $problem ??= $variant->is_active ? $result['problem'] : null;
        }

        if (! $isPriced) {
            $problem = ExchangeRate::rate() === null ? 'Tečaj USD nije upisan u postavkama agenta.' : 'Dobavljač ne nudi dostavu u izabranu državu ili je dostava prespora.';
        }

        $active = $product->variants->where('is_active', true);
        $product->update([
            'problem' => $problem, 'needs_reprice' => false,
            'cost_min' => $active->min('cost'), 'price_min' => $active->min('price'), 'margin_min' => $active->min('margin'),
        ]);
        $this->publisher->refresh($product);
    }

    /** Točna dostava i cijena, neposredno prije objave. */
    public function prepare(SupplierProduct $product, SupplierAdapter $api): void
    {
        if (! $product->shipping_is_exact) {
            $this->shipping($product, $api, isExact: true);
        }

        $this->reprice($product);
    }

    /** Zaustavlja prodaju, a podatke zadržava. */
    public function withdraw(SupplierProduct $product, string $reason): void
    {
        if ($product->status === SupplierProductStatus::Archived) {
            $product->update(['synced_at' => now()]);

            return;
        }

        $this->log($product, 'status', $product->status->getLabel(), $reason);
        $product->variants()->update(['stock' => 0]);
        $product->update(['stock' => 0, 'is_available' => false, 'problem' => $reason, 'synced_at' => now(), 'status' => SupplierProductStatus::Archived]);
        $this->publisher->refresh($product);
    }

    /** Zaliha je nepoznata, pa se prodaja zaustavlja do prve uspješne provjere. */
    public function suspend(SupplierProduct $product, string $reason): void
    {
        if ($product->stock > 0) {
            $this->log($product, 'stock', $product->stock, 0);
        }
        $product->variants()->update(['stock' => 0]);
        $product->update(['stock' => 0, 'is_available' => false, 'problem' => $reason]);
        $this->publisher->refresh($product);
    }

    private function update(SupplierProduct $product, array $data, SupplierAdapter $api): void
    {
        [$oldStock, $oldFrom, $oldShipping] = [$product->stock, $product->ship_from, $product->shipping_cost];
        $costs = $product->variants()->pluck('cost_usd', 'id');
        // Nakon neuspjelih provjera razlog se briše ponovnim računanjem.
        $hadFailures = $product->sync_failures > 0 || $product->status === SupplierProductStatus::Archived;

        DB::transaction(function () use ($product, $data) {
            if ($product->sku !== $data['sku']) {
                $this->log($product, 'sku', $product->sku, $data['sku']);
            }

            $product->update($this->original($product->supplier, $data) + ['supplier_product_id' => $data['id'], 'sku' => $data['sku'], 'synced_at' => now(), 'sync_failures' => 0]);
            $this->variants($product, $data['variants'], isNew: false);
        });

        if (! $data['is_on_sale']) {
            $this->withdraw($product, 'Dobavljač je zaustavio prodaju.');

            return;
        }

        // Proizvod koji se vratio u ponudu opet prolazi pravila objave.
        if ($product->status === SupplierProductStatus::Archived) {
            $product->update(['status' => $product->published_at ? SupplierProductStatus::Published : SupplierProductStatus::Imported]);
            $this->log($product, 'status', SupplierProductStatus::Archived->getLabel(), $product->status->getLabel());
        }

        $isPublished = $product->isPublished();
        if ($product->shipping_checked_at === null || $product->ship_from !== $oldFrom || $product->shipping_checked_at->lt(now()->subDays(3))) {
            $this->shipping($product, $api, isExact: $isPublished);
        }

        if (($oldStock > 0) !== ($product->stock > 0)) {
            $this->log($product, 'stock', $oldStock, $product->stock);
        }

        $isCostChanged = $product->variants()->pluck('cost_usd', 'id')->toArray() !== $costs->toArray();
        if ($hadFailures || $isCostChanged || $product->needs_reprice || $product->shipping_cost !== $oldShipping || $product->price_min === null) {
            if (AutomationRule::isOn($isPublished ? AutomationRule::SYNC_PRICES : AutomationRule::PRICING)) {
                $this->reprice($product);

                return;
            }
            $product->update(['needs_reprice' => true]);
        }

        $this->publisher->refresh($product);
    }

    private function original(Supplier $supplier, array $data): array
    {
        $category = null;
        if ($data['category_id']) {
            $path = Str::limit((string) ($data['category_path'] ?: $data['category_id']), 490, '');
            $category = SupplierCategory::firstOrCreate(['supplier_id' => $supplier->id, 'external_id' => $data['category_id']], ['name' => Str::limit(trim(Str::afterLast($path, '>')), 250, ''), 'path' => $path]);
        }

        return [
            'supplier_category_id' => $category?->id,
            'original_name' => Str::limit($data['name'], 490, ''),
            'original_description' => $data['description'],
            'original_images' => $data['images'],
            'original_data' => $data['data'],
            'rating' => $data['rating'],
            'name_key' => self::nameKey($data['name']),
            'image_key' => isset($data['images'][0]) ? hash('sha256', $data['images'][0]) : null,
        ];
    }

    /** @param array<int, array> $variants */
    private function variants(SupplierProduct $product, array $variants, bool $isNew): void
    {
        $from = $this->shipFrom($variants);
        $existing = $product->variants()->get()->keyBy('supplier_variant_id');
        $total = 0;
        $kept = [];

        foreach (array_slice($variants, 0, max(1, (int) Settings::get('max_variants'))) as $data) {
            $stock = $this->stock($data['inventory'], $from);
            $values = [
                'sku' => $data['sku'], 'label' => $data['label'], 'image' => $data['image'], 'weight' => $data['weight'],
                'cost_usd' => $data['cost'], 'inventory' => $data['inventory'], 'stock' => $stock, 'is_active' => true,
            ];

            // Isti artikal s novim ID-jem dobavljača prepoznaje se po šifri.
            $variant = $existing[$data['id']] ?? $existing->first(fn (SupplierProductVariant $v) => $v->sku === $data['sku'] && ! in_array($v->id, $kept, true));

            if ($variant) {
                foreach (['cost_usd' => 'cost', 'sku' => 'sku'] as $column => $field) {
                    if ((string) $variant->$column !== ($column === 'cost_usd' ? number_format($data['cost'], 2, '.', '') : $data['sku'])) {
                        $this->log($product, $field, $variant->$column, $values[$column], $data['sku']);
                    }
                }
                if (($variant->stock > 0) !== ($stock > 0)) {
                    $this->log($product, 'stock', $variant->stock, $stock, $data['sku']);
                }
                $variant->update($values + ['supplier_variant_id' => $data['id']]);
            } else {
                $variant = $product->variants()->create($values + ['supplier_variant_id' => $data['id']]);
                $isNew ?: $this->log($product, 'variant', null, 'Nova: '.($data['label'] ?? $data['sku']), $data['sku']);
            }

            $kept[] = $variant->id;
            $total += $stock;
        }

        foreach ($existing->whereNotIn('id', $kept)->where('is_active', true) as $variant) {
            $variant->update(['is_active' => false, 'stock' => 0]);
            $this->log($product, 'variant', $variant->label ?? $variant->sku, 'Više nije u ponudi', $variant->sku);
        }

        $product->update(['stock' => $total, 'is_available' => $total > 0, 'ship_from' => $from]);
    }

    /** Skladište u EU ima prednost jer je dostava brža i nema carine. */
    private function shipFrom(array $variants): ?string
    {
        $totals = [];
        foreach ($variants as $variant) {
            foreach (array_keys($variant['inventory']) as $country) {
                $totals[$country] = ($totals[$country] ?? 0) + $this->stock($variant['inventory'], $country);
            }
        }
        arsort($totals);

        $eu = array_intersect_key($totals, array_flip(config('dropshipping.eu')));
        $home = $eu[Settings::get('country')] ?? 0;

        return match (true) {
            $home > 0 => Settings::get('country'),
            array_sum($eu) > 0 => (string) array_key_first($eu),
            (bool) Settings::get('only_eu') => $eu ? (string) array_key_first($eu) : null,
            default => $totals ? (string) array_key_first($totals) : null,
        };
    }

    private function isInEu(array $variants): bool
    {
        $from = $this->shipFrom($variants);

        return in_array($from, config('dropshipping.eu'), true) && collect($variants)->contains(fn (array $variant) => $this->stock($variant['inventory'], $from) > 0);
    }

    private function stock(array $inventory, ?string $country): int
    {
        $row = $country !== null ? ($inventory[$country] ?? null) : null;
        $stock = $row ? (int) $row[Settings::get('verified_stock_only') ? 'verified' : 'total'] : 0;

        return max(0, min(100000, $stock - (int) Settings::get('stock_buffer')));
    }

    /** Najjeftinija dostava koja poštuje najduži dozvoljeni rok. */
    private function shipping(SupplierProduct $product, SupplierAdapter $api, bool $isExact): void
    {
        $variant = $product->variants()->where('is_active', true)->orderByDesc('weight')->first();
        $ask = fn () => $api->shipping([['variant_id' => $variant->supplier_variant_id, 'quantity' => 1]], $product->ship_from, Settings::get('country'));
        $options = match (true) {
            ! $variant || ! $product->ship_from => [],
            $isExact => $ask(),
            // Pri uvozu je dovoljna procjena: roba iste težine i vrste iz istog skladišta ima istu dostavu. To štedi pola kvote.
            default => Cache::remember('dropshipping-dostava-'.sha1(json_encode([$product->supplier_id, $product->ship_from, Settings::get('country'), (int) ceil(($variant->weight ?? 0) / 100), $product->original_data['productProEnSet'] ?? null])), now()->addDays(7), $ask),
        };
        $option = self::chooseShipping($options);
        $cost = $option && ExchangeRate::rate() ? round(ExchangeRate::toShop($option['cost']), 2) : null;

        if ($product->shipping_checked_at && number_format((float) $product->shipping_cost, 2) !== number_format((float) $cost, 2)) {
            $this->log($product, 'shipping', $product->shipping_cost, $cost ?? 'Nije dostupna');
        }

        $product->update([
            'shipping_is_exact' => $isExact, 'shipping_cost' => $cost, 'shipping_method' => $option['method'] ?? null,
            'delivery_days_min' => $option['days_min'] ?? null, 'delivery_days_max' => $option['days_max'] ?? null,
            // Bez kursa se dostava ne može preračunati, pa se pita ponovo.
            'shipping_checked_at' => ExchangeRate::rate() ? now() : null,
        ]);
    }

    /** @param array<int, array{method: string, cost: float, days_min: ?int, days_max: ?int}> $options */
    public static function chooseShipping(array $options): ?array
    {
        $limit = (int) Settings::get('max_delivery_days');

        return collect($options)->filter(fn (array $option) => $limit < 1 || ($option['days_max'] !== null && $option['days_max'] <= $limit))->sortBy('cost')->first();
    }

    /** Isti naziv ili ista glavna fotografija kod drugog proizvoda znači da je to vjerovatno ista roba. */
    private function duplicate(SupplierProduct $product): ?int
    {
        return SupplierProduct::whereKeyNot($product->id)
            ->where(fn ($query) => $query->where('name_key', $product->name_key)->when($product->image_key, fn ($q, $key) => $q->orWhere('image_key', $key)))
            ->orderBy('id')->value('id');
    }

    /** Redoslijed riječi, velika slova i znakovi nisu važni. */
    public static function nameKey(string $name): string
    {
        $words = array_unique(Text::words(preg_replace('/[^\p{L}\p{N}]+/u', ' ', $name)));
        sort($words);

        return hash('sha256', implode(' ', $words));
    }

    private function log(SupplierProduct $product, string $field, mixed $old, mixed $new, ?string $sku = null): void
    {
        ProductSyncLog::create([
            'created_at' => now(),
            'supplier_product_id' => $product->id, 'sku' => $sku ?? $product->sku, 'field' => $field,
            'old' => $old === null ? null : Str::limit((string) $old, 490), 'new' => $new === null ? null : Str::limit((string) $new, 490), 'created_at' => now(),
        ]);
    }
}
