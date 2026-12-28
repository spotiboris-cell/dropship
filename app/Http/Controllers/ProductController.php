<?php

namespace App\Http\Controllers;

use App\Models\Product;

class ProductController extends Controller
{
    public function show(string $slug)
    {
        $product = Product::active()->where('slug', $slug)
            ->with(['images', 'brand', 'codes', 'specs.attribute', 'categories.parent'])->firstOrFail();

        $category = $product->primaryCategory();

        $similar = Product::active()->where('stock', '>', 0)->with('mainImage')->has('images')
            ->whereKeyNot($product->id)
            ->when($category, fn ($q) => $q->whereHas('categories', fn ($q) => $q->whereKey($category->id)))
            ->orderByRaw('brand_id <=> ? DESC', [$product->brand_id])
            ->orderByDesc('sold_count')->orderBy('id')->limit(4)->get();

        return view('product', compact('product', 'category', 'similar'));
    }
}
