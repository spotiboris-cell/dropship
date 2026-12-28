<?php

namespace App\Http\Controllers;

use App\Models\Banner;
use App\Models\Category;
use App\Models\Product;

class HomeController extends Controller
{
    public function __invoke()
    {
        $products = fn () => Product::active()->where('stock', '>', 0)->with('mainImage');

        $sale = $products()->discounted()->orderByRaw('(price - sale_price) DESC')->limit(3)->get();
        // Dok nema prodaje, administrator bira oznakom „Najprodavanije“.
        $best = $products()
            ->where(fn ($q) => $q->where('sold_count', '>', 0)->orWhereHas('labels', fn ($q) => $q->where('slug', 'najprodavanije')))
            ->orderByDesc('sold_count')->orderByDesc('id')->limit(4)->get();
        $recommended = $products()->has('images')
            ->whereHas('labels', fn ($q) => $q->where('slug', 'istaknuto'))
            ->whereNotIn('id', $best->pluck('id'))->limit(8)->get();

        return view('home', [
            'categories' => $this->categories(),
            'best' => $best,
            'sale' => $sale,
            'recommended' => $recommended,
            'banner' => Banner::where('is_active', true)
                ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
                ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
                ->latest('id')->first(),
        ]);
    }

    /** Glavne kategorije s brojem aktivnih proizvoda u podkategorijama. */
    private function categories()
    {
        return Category::whereNull('parent_id')->where('is_visible', true)->orderBy('position')
            ->with(['children' => fn ($q) => $q->withCount(['products' => fn ($q) => $q->active()])])
            ->withCount(['products' => fn ($q) => $q->active()])
            ->get()
            ->each(fn (Category $c) => $c->total = $c->products_count + $c->children->sum('products_count'));
    }
}
