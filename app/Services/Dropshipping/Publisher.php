<?php

namespace App\Services\Dropshipping;

use App\Enums\Dropshipping\DropshippingOrderStatus;
use App\Enums\Dropshipping\SupplierProductStatus;
use App\Enums\ProductStatus;
use App\Models\Dropshipping\DropshippingOrder;
use App\Models\Dropshipping\SupplierProduct;
use App\Models\Dropshipping\SupplierProductVariant;
use App\Models\Dropshipping\SupplierSyncLog;
use App\Models\Label;
use App\Models\Product;
use App\Support\ProductSafety;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Od proizvoda dobavljača pravi proizvode webshopa i održava ih.
 * Uz svaku varijantu pamti što je zadnje upisao: ako u proizvodu stoji nešto drugo, to je ručna izmjena i ne dira se.
 */
class Publisher
{
    /** Oznake koje biraju proizvode za početnu stranicu dodjeljuje samo administrator. */
    private const RESERVED_LABELS = ['istaknuto', 'najprodavanije', 'novo'];

    private const MAX_LABELS = 5;

    public function __construct(private PriceCalculator $prices) {}

    /** @return string[] razlozi zbog kojih se proizvod ne može objaviti; prazno znači da može */
    public function blockers(SupplierProduct $product): array
    {
        $product->loadMissing('supplierCategory');

        return array_values(array_filter([
            $product->status === SupplierProductStatus::Archived ? 'Dobavljač ga više ne prodaje.' : null,
            blank($product->name) ? 'Nema naziv na hrvatskom.' : null,
            $product->shopCategoryId() === null ? 'Nema kategoriju u webshopu.' : null,
            $product->stock < 1 ? 'Nema ga na zalihi.' : null,
            ($missing = ProductSafety::missing($product)) !== [] ? 'Nedostaju podaci o sigurnosti: '.implode(', ', $missing).'.' : null,
            $product->price_min === null ? 'Nema prodajnu cijenu.' : null,
            $product->problem,
        ]));
    }

    /** Pravi proizvode za varijante koje ih još nemaju. Može se pozvati više puta. */
    public function publish(SupplierProduct $product): void
    {
        $product->load(['variants.product', 'supplierCategory']);
        $photos = [];

        foreach ($product->variants->where('is_active', true)->whereNull('product_id') as $variant) {
            if ($variant->price === null) {
                continue;
            }

            $images = $this->photos($product, $variant, $photos);
            DB::transaction(fn () => $this->create($product, $variant, $images));
        }

        $product->update(['status' => SupplierProductStatus::Published, 'published_at' => $product->published_at ?? now()]);
        $this->refresh($product);
    }

    /** Sakriva proizvod u webshopu dok ga administrator ponovo ne objavi. */
    public function pause(SupplierProduct $product): void
    {
        $product->update(['status' => SupplierProductStatus::Paused]);
        $this->refresh($product);
    }

    /** Prenosi cijenu, zalihu, sadržaj i vidljivost u već napravljene proizvode. */
    public function refresh(SupplierProduct $product): void
    {
        $product->load(['variants.product', 'supplierCategory']);
        $variants = $product->variants->whereNotNull('product_id')->filter(fn (SupplierProductVariant $variant) => $variant->product !== null);

        if ($variants->isEmpty()) {
            return;
        }

        $reserved = $this->reserved($variants->pluck('id')->all());
        foreach ($variants as $variant) {
            DB::transaction(fn () => $this->write($product, $variant, $reserved[$variant->id] ?? 0));
        }

        $this->chooseMain($variants->map(fn (SupplierProductVariant $variant) => $variant->product->refresh()));
    }

    private function create(SupplierProduct $product, SupplierProductVariant $variant, array $images): void
    {
        $name = $this->name($product, $variant);
        $sku = $variant->sku;
        // Šifra je u webshopu jedinstvena, a isti artikal može doći i od drugog dobavljača.
        for ($i = 2; Product::where('sku', $sku)->exists(); $i++) {
            $sku = "$variant->sku-$i";
        }

        $item = Product::create([
            'name' => $name, 'slug' => Product::freeSlug($name), 'sku' => $sku, 'description' => $product->description,
            'price' => $variant->price, 'stock' => 0, 'status' => ProductStatus::Hidden, 'variant_label' => $variant->label,
            'warranty_months' => 24, 'seo_title' => $this->isSingle($product) ? $product->seo_title : null, 'seo_description' => $product->seo_description,
        ]);
        foreach ($images as $position => $path) {
            $item->images()->create(['path' => $path, 'position' => $position]);
        }

        $variant->update(['product_id' => $item->id, 'written' => [
            'price' => $item->price, 'name' => $name, 'description' => $item->description, 'seo_title' => $item->seo_title,
            'seo_description' => $item->seo_description, 'status' => ProductStatus::Hidden->value, 'category' => null,
        ]]);
        $variant->setRelation('product', $item);
        $this->labels($product, $item);
    }

    private function write(SupplierProduct $product, SupplierProductVariant $variant, int $reserved): void
    {
        $item = Product::whereKey($variant->product_id)->lockForUpdate()->first();
        if (! $item) {
            return;
        }

        $written = $variant->written ?? [];
        $keepsPrice = $this->isManual($written, 'price', $item->price) && ! Settings::get('overwrite_manual_price');

        if (! $keepsPrice && $variant->price !== null && ! $product->needs_reprice) {
            $item->price = $written['price'] = number_format((float) $variant->price, 2, '.', '');
        }

        $content = ['name' => $this->name($product, $variant), 'description' => $product->description, 'seo_title' => $this->isSingle($product) ? $product->seo_title : null, 'seo_description' => $product->seo_description];
        // Prije nadogradnje baze ovih stupaca nema.
        if (array_key_exists('manufacturer', $item->getAttributes())) {
            $content += $product->only(array_keys(ProductSafety::FIELDS));
        }
        foreach ($content as $field => $value) {
            if (! $this->isManual($written, $field, $item->$field) || Settings::get('overwrite_manual_content')) {
                $item->$field = $written[$field] = $value;
            }
        }

        $category = $product->shopCategoryId();
        $current = $item->categories()->wherePivot('is_primary', true)->value('categories.id');
        if ($category && $category !== $current && (! $this->isManual($written, 'category', $current) || Settings::get('overwrite_manual_content'))) {
            $item->categories()->sync([$category => ['is_primary' => true]]);
            $written['category'] = $category;
        }

        // Akcija postavljena prije poskupljenja može prodavati ispod dozvoljene zarade.
        if ($item->isOnSale() && $variant->cost !== null && $this->prices->result((float) $item->sale_price, (float) $variant->cost)['problem']) {
            SupplierSyncLog::write('cijene', "Akcijska cijena za $item->sku je uklonjena jer zarada više nije dovoljna.", 'warning', $product->supplier_id);
            $item->sale_price = null;
        }

        $stock = $product->status === SupplierProductStatus::Archived || ! $variant->is_active ? 0 : max(0, $variant->stock - $reserved);
        $isProfitable = $variant->cost !== null && $this->prices->result((float) $item->price, (float) $variant->cost)['problem'] === null;
        $isVisible = $product->isPublished() && $variant->is_active && $isProfitable && ($stock > 0 || Settings::get('when_out_of_stock') !== 'sakrij');

        if (! $isVisible) {
            $item->status = ProductStatus::Hidden;
            // Proizvod koji je administrator sam sakrio ostaje skriven i kad se roba vrati.
            if (($written['status'] ?? null) !== ProductStatus::Active->value || $item->getOriginal('status') === ProductStatus::Active) {
                $written['status'] = ProductStatus::Hidden->value;
            }
        } elseif (! $this->isManual($written, 'status', $item->status->value)) {
            $item->status = ProductStatus::Active;
            $written['status'] = ProductStatus::Active->value;
        }

        if ($item->stock !== $stock) {
            $item->stockMovements()->create(['change' => $stock - $item->stock, 'stock_after' => $stock, 'reason' => 'zaliha dobavljača']);
            $item->stock = $stock;
        }

        $item->save();
        $variant->update(['written' => $written]);
    }

    private function isManual(array $written, string $field, mixed $current): bool
    {
        return array_key_exists($field, $written) && (string) $written[$field] !== (string) $current;
    }

    /** U listama se vidi jedna varijanta. Kad ona nema zalihu, mijenja je ona koja ima. */
    private function chooseMain($items): void
    {
        $main = $items->firstWhere('variant_of_id', null);
        $isGood = fn (?Product $item) => $item !== null && $item->isAvailable();

        if (! $isGood($main)) {
            $main = $items->filter($isGood)->sortBy('price')->first() ?? $main ?? $items->first();
        }

        Product::whereKey($items->pluck('id'))->whereKeyNot($main->id)->where(fn ($q) => $q->whereNull('variant_of_id')->orWhere('variant_of_id', '!=', $main->id))->update(['variant_of_id' => $main->id]);
        Product::whereKey($main->id)->whereNotNull('variant_of_id')->update(['variant_of_id' => null]);
    }

    /**
     * Naručeno, a dobavljač još ne zna: tu robu ne smijemo prodati još jednom.
     *
     * @param  int[]  $variantIds
     * @return array<int, int>
     */
    private function reserved(array $variantIds): array
    {
        $sums = [];
        $states = [DropshippingOrderStatus::AwaitingPayment, DropshippingOrderStatus::AwaitingApproval, DropshippingOrderStatus::Queued, DropshippingOrderStatus::Sending, DropshippingOrderStatus::Failed];

        foreach (DropshippingOrder::whereIn('status', $states)->pluck('lines') as $lines) {
            foreach ($lines as $line) {
                if (in_array($line['id'], $variantIds, true)) {
                    $sums[$line['id']] = ($sums[$line['id']] ?? 0) + $line['quantity'];
                }
            }
        }

        return $sums;
    }

    /** @param array<string, ?string> $done već preuzete adrese, jer varijante dijele fotografije */
    private function photos(SupplierProduct $product, SupplierProductVariant $variant, array &$done): array
    {
        $urls = array_slice(array_unique(array_filter([$variant->image, ...($product->original_images ?? [])])), 0, max(1, (int) Settings::get('max_images')));
        $paths = [];

        foreach ($urls as $url) {
            if (! array_key_exists($url, $done)) {
                try {
                    $done[$url] = RemotePhoto::save($url, $product->sku);
                } catch (Throwable $e) {
                    report($e);
                    $done[$url] = null;
                }
            }
            $done[$url] === null ?: $paths[] = $done[$url];
        }

        if ($urls !== [] && $paths === []) {
            SupplierSyncLog::write('objava', "Nijedna fotografija za $variant->sku nije preuzeta.", 'warning', $product->supplier_id);
        }

        return $paths;
    }

    private function labels(SupplierProduct $product, Product $item): void
    {
        $ids = collect($product->tags ?? [])->mapWithKeys(fn ($tag) => [Str::slug((string) $tag) => Str::limit((string) $tag, 60, '')])
            ->except([...self::RESERVED_LABELS, ''])->take(self::MAX_LABELS)
            ->map(fn (string $name, string $slug) => Label::firstOrCreate(['slug' => $slug], ['name' => $name])->id);

        $item->labels()->syncWithoutDetaching($ids->values()->all());
    }

    private function name(SupplierProduct $product, SupplierProductVariant $variant): string
    {
        $label = $this->isSingle($product) ? '' : (string) $variant->label;

        return $label === '' ? Str::limit($product->displayName(), 250, '') : Str::limit($product->displayName(), max(20, 245 - mb_strlen($label)), '').", $label";
    }

    private function isSingle(SupplierProduct $product): bool
    {
        return $product->variants->where('is_active', true)->count() < 2;
    }
}
