<?php

namespace App\Http\Controllers;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    public function index()
    {
        return view('categories', [
            'categories' => Category::whereNull('parent_id')->where('is_visible', true)
                ->with('children.parent')->orderBy('position')->get(),
        ]);
    }

    public function show(Request $request, string $main, ?string $sub = null)
    {
        $parent = Category::whereNull('parent_id')->where('slug', $main)->where('is_visible', true)
            ->with('children.parent')->firstOrFail();
        $category = $sub ? $parent->children->firstWhere('slug', $sub) ?? abort(404) : $parent;
        $ids = $sub ? [$category->id] : [$parent->id, ...$parent->children->pluck('id')];

        $inCategory = fn () => Product::listed()->whereHas('categories', fn ($q) => $q->whereIn('categories.id', $ids));

        $brands = Brand::whereHas('products', fn ($q) => $q->listed()->whereHas('categories', fn ($q) => $q->whereIn('categories.id', $ids)))
            ->withCount(['products' => fn ($q) => $q->listed()->whereHas('categories', fn ($q) => $q->whereIn('categories.id', $ids))])
            ->orderByDesc('products_count')->orderBy('name')->get();

        $filters = [
            'marka' => $brands->firstWhere('slug', $request->query('marka'))?->slug,
            'od' => $this->amount($request->query('od')),
            'do' => $this->amount($request->query('do')),
            'dostupno' => $request->boolean('dostupno'),
            'red' => in_array($request->query('red'), ['cijena', '-cijena', 'naziv', 'novo'], true) ? $request->query('red') : null,
        ];

        $current = 'CASE WHEN sale_price > 0 AND sale_price < price THEN sale_price ELSE price END';

        $products = $inCategory()->with('mainImage')
            ->when($filters['marka'], fn ($q, $slug) => $q->whereRelation('brand', 'slug', $slug))
            ->when($filters['od'] !== null, fn ($q) => $q->whereRaw("$current >= ?", [$filters['od']]))
            ->when($filters['do'] !== null, fn ($q) => $q->whereRaw("$current <= ?", [$filters['do']]))
            ->when($filters['dostupno'], fn ($q) => $q->where('stock', '>', 0));

        match ($filters['red']) {
            'cijena' => $products->orderByRaw($current),
            '-cijena' => $products->orderByRaw("$current DESC"),
            'naziv' => $products->orderBy('name'),
            'novo' => $products->orderByDesc('id'),
            default => $products->orderByRaw('stock > 0 DESC')->orderByDesc('sold_count')->withExists('images')->orderByDesc('images_exists')->orderByDesc('id'),
        };

        return view('category', [
            'parent' => $parent,
            'category' => $category,
            'brands' => $brands,
            'filters' => $filters,
            'products' => $products->orderBy('id')->paginate(24)->withQueryString(),
        ]);
    }

    private function amount(mixed $value): ?float
    {
        $value = is_string($value) ? str_replace(',', '.', $value) : null;

        return is_numeric($value) && $value >= 0 ? (float) $value : null;
    }
}
