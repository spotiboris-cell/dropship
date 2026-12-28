<?php

namespace App\Services;

use App\Models\Product;
use App\Support\Text;
use Illuminate\Database\Eloquent\Builder;

class ProductSearch
{
    /**
     * Redoslijed: tačna oznaka, početak oznake, pa naziv koji sadrži sve riječi.
     */
    public function query(string $term): Builder
    {
        $whole = Text::normalize($term);
        $words = Text::words($term);
        $query = Product::query()->active();

        if ($whole === '') {
            return $query->whereRaw('1 = 0');
        }

        $exact = 'EXISTS (SELECT 1 FROM product_codes c WHERE c.product_id = products.id AND c.normalized = ?)';
        $prefix = 'EXISTS (SELECT 1 FROM product_codes c WHERE c.product_id = products.id AND c.normalized LIKE ?)';

        return $query
            ->where(function (Builder $query) use ($whole, $words, $exact, $prefix) {
                $query->whereRaw($exact, [$whole]);

                if (strlen($whole) >= 3) {
                    $query->orWhereRaw($prefix, [$whole.'%'])
                        ->orWhereRaw("REPLACE(search_text, ' ', '') LIKE ?", ['%'.$whole.'%']);
                }

                $query->orWhere(function (Builder $query) use ($words) {
                    foreach ($words as $word) {
                        $query->where('search_text', 'like', '%'.$word.'%');
                    }
                });
            })
            ->orderByRaw("CASE WHEN $exact THEN 0 WHEN $prefix THEN 1 ELSE 2 END", [$whole, $whole.'%'])
            ->orderByRaw('stock > 0 DESC')
            ->orderByDesc('sold_count')
            ->orderBy('name');
    }
}
