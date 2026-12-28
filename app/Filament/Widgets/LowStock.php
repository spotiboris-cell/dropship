<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Products\ProductResource;
use App\Models\Product;
use Filament\Widgets\Widget;

class LowStock extends Widget
{
    /** Koliko komada se smatra niskom zalihom. */
    private const LIMIT = 2;

    protected static ?int $sort = 9;

    protected string $view = 'filament.product-list';

    protected function getViewData(): array
    {
        return [
            'heading' => 'Niska zaliha',
            'empty' => 'Svi aktivni proizvodi imaju više od '.self::LIMIT.' komada.',
            'rows' => Product::active()->where('stock', '<=', self::LIMIT)->orderByDesc('sold_count')->orderBy('stock')->orderBy('name')->limit(10)->get()
                ->map(fn (Product $p) => [
                    'name' => $p->name,
                    'url' => ProductResource::getUrl('edit', ['record' => $p]),
                    'value' => "$p->stock kom.",
                    'note' => $p->sku,
                ]),
        ];
    }
}
