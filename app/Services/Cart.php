<?php

namespace App\Services;

use App\Models\Product;
use App\Support\Shop;
use App\Support\Text;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Collection;

/** Korpa u sesiji: [id proizvoda => količina]. Cijene se uvijek čitaju iz baze. */
class Cart
{
    private const KEY = 'cart';

    public function __construct(private Session $session) {}

    /** @return array<int, int> */
    public function quantities(): array
    {
        return $this->session->get(self::KEY, []);
    }

    public function add(Product $product, int $quantity): void
    {
        $this->set($product, ($this->quantities()[$product->id] ?? 0) + $quantity);
    }

    public function set(Product $product, int $quantity): void
    {
        $items = $this->quantities();
        $quantity = $product->isAvailable() ? min($quantity, $product->stock) : 0;

        if ($quantity < 1) {
            unset($items[$product->id]);
        } else {
            $items[$product->id] = $quantity;
        }

        $this->session->put(self::KEY, $items);
    }

    public function clear(): void
    {
        $this->session->forget(self::KEY);
    }

    /** @return Collection<int, array{product: Product, quantity: int, total: float}> */
    public function lines(): Collection
    {
        $items = $this->quantities();

        if ($items === []) {
            return collect();
        }

        return Product::active()->with('mainImage')->whereKey(array_keys($items))->get()
            ->map(fn (Product $product) => [
                'product' => $product,
                'quantity' => min($items[$product->id], $product->stock),
            ])
            ->filter(fn (array $line) => $line['quantity'] > 0)
            ->map(fn (array $line) => $line + ['total' => round((float) $line['product']->currentPrice() * $line['quantity'], 2)])
            ->sortBy(fn (array $line) => array_search($line['product']->id, array_keys($items), true))
            ->values();
    }

    /** Sažetak za prikaz korpe u pregledniku. */
    public function summary(): array
    {
        $lines = $this->lines();
        $subtotal = round($lines->sum('total'), 2);
        $delivery = $lines->isEmpty() ? 0.0 : Shop::deliveryFor($subtotal);
        $limit = Shop::freeDeliveryOver();

        return [
            'count' => $lines->sum('quantity'),
            'lines' => $lines->map(fn (array $line) => [
                'id' => $line['product']->id,
                'name' => $line['product']->name,
                'url' => $line['product']->url(),
                'image' => $line['product']->imageUrl(),
                'quantity' => $line['quantity'],
                'max' => $line['product']->stock,
                'total' => Text::km($line['total']),
            ])->all(),
            'subtotal' => Text::km($subtotal),
            'delivery' => $delivery > 0 ? Text::km($delivery) : 'Besplatna',
            'total' => Text::km($subtotal + $delivery),
            'progress' => $limit > 0 ? (int) min(100, max(6, round($subtotal / $limit * 100))) : 100,
            'message' => $delivery > 0
                ? 'Dostava '.Text::shortKm($delivery).'. Besplatna je za narudžbe preko '.Text::shortKm($limit).'.'
                : 'Dostava je besplatna.',
        ];
    }
}
