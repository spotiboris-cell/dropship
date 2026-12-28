<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Services\Dropshipping\Module;
use App\Services\Payments;

class ProductController extends Controller
{
    public function show(string $slug)
    {
        $product = Product::active()->where('slug', $slug)
            ->with(['images', 'brand', 'codes', 'specs.attribute', 'categories.parent'])->firstOrFail();

        $category = $product->primaryCategory();

        $similar = Product::listed()->where('stock', '>', 0)->with('mainImage')->has('images')
            ->whereKeyNot([$product->id, ...array_filter([$product->variant_of_id])])
            ->when($category, fn ($q) => $q->whereHas('categories', fn ($q) => $q->whereKey($category->id)))
            ->orderByRaw('brand_id <=> ? DESC', [$product->brand_id])
            ->orderByDesc('sold_count')->orderBy('id')->limit(4)->get();

        return view('product', compact('product', 'category', 'similar') + ['variants' => $product->siblings(), 'delivery' => $this->supplierDelivery($product), 'payment' => Payments::text([$product->id])]);
    }

    /** Roba dobavljača stiže u njegovom roku, a ne u roku trgovine. */
    private function supplierDelivery(Product $product): ?string
    {
        $source = Module::isReady() ? $product->supplierVariant?->supplierProduct : null;

        return match (true) {
            $source === null => null,
            $source->delivery_days_max === null => 'Rok dostave javljamo poslije narudžbe',
            $source->delivery_days_min === $source->delivery_days_max => "Dostava traje $source->delivery_days_max dana od slanja paketa",
            default => "Dostava traje $source->delivery_days_min do $source->delivery_days_max dana od slanja paketa",
        };
    }
}
