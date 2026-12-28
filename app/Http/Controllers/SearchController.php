<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Services\ProductSearch;
use App\Support\Text;
use Illuminate\Http\Request;

class SearchController extends Controller
{
    public function index(Request $request, ProductSearch $search)
    {
        $term = $this->term($request);

        return view('search', [
            'term' => $term,
            'products' => $search->query($term)->with('mainImage')->paginate(24)->withQueryString(),
        ]);
    }

    public function suggest(Request $request, ProductSearch $search)
    {
        $term = $this->term($request);

        return response()->json(
            $search->query($term)->with('mainImage')->limit(5)->get()->map($this->present(...))
        );
    }

    private function term(Request $request): string
    {
        $term = $request->query('q');

        return is_string($term) ? mb_substr(trim($term), 0, 100) : '';
    }

    private function present(Product $product): array
    {
        return [
            'id' => $product->id,
            'name' => $product->name,
            'url' => $product->url(),
            'image' => $product->imageUrl(),
            'price' => Text::km($product->currentPrice()),
            'available' => $product->isAvailable(),
        ];
    }
}
