<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Support\Period;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Podaci za nadzornu ploču. Prodaja ne uključuje otkazane i vraćene narudžbe ni dostavu. */
class SalesReport
{
    public function __construct(private Period $period) {}

    /** @return array{revenue: float, orders: int, average: float, pieces: int} */
    public function totals(): array
    {
        $sums = $this->sales()->selectRaw('COUNT(*) AS orders, COALESCE(SUM(subtotal), 0) AS revenue')->toBase()->first();

        return [
            'revenue' => (float) $sums->revenue,
            'orders' => (int) $sums->orders,
            'average' => $sums->orders > 0 ? round($sums->revenue / $sums->orders, 2) : 0.0,
            'pieces' => (int) $this->items()->sum('quantity'),
        ];
    }

    /** @return array<string, float> */
    public function dailyRevenue(): array
    {
        return $this->daily('SUM(subtotal)');
    }

    /** @return array<string, float> */
    public function dailyOrders(): array
    {
        return $this->daily('COUNT(*)');
    }

    /** @return Collection<string, int> naziv statusa => broj narudžbi */
    public function statuses(): Collection
    {
        $counts = $this->period->apply(Order::query())->selectRaw('status, COUNT(*) AS total')->groupBy('status')->toBase()->pluck('total', 'status');

        return collect(OrderStatus::cases())->mapWithKeys(fn (OrderStatus $s) => [$s->getLabel() => (int) ($counts[$s->value] ?? 0)]);
    }

    /** @return Collection<string, float> glavna kategorija => promet */
    public function categories(): Collection
    {
        return $this->items()
            ->leftJoin('category_product', fn ($join) => $join->on('category_product.product_id', '=', 'order_items.product_id')->where('category_product.is_primary', true))
            ->leftJoin('categories', 'categories.id', '=', 'category_product.category_id')
            ->leftJoin('categories as main', 'main.id', '=', 'categories.parent_id')
            ->selectRaw("COALESCE(main.name, categories.name, 'Bez kategorije') AS label, SUM(order_items.total) AS revenue")
            ->groupBy('label')->orderByDesc('revenue')->toBase()->pluck('revenue', 'label')->map(fn ($v) => (float) $v);
    }

    /** @return Collection<string, int> mjesto => broj narudžbi */
    public function cities(int $limit = 8): Collection
    {
        return $this->sales()->toBase()->get(['city'])
            ->countBy(fn ($o) => mb_convert_case(trim(preg_replace('/\s+/u', ' ', $o->city)), MB_CASE_TITLE))
            ->sortDesc()->take($limit);
    }

    /** @return Collection<int, object{product_id: ?int, name: string, sku: string, pieces: int, revenue: float}> */
    public function products(int $limit = 10): Collection
    {
        return $this->items()
            ->selectRaw('MAX(order_items.product_id) AS product_id, MAX(order_items.name) AS name, order_items.sku, SUM(order_items.quantity) AS pieces, SUM(order_items.total) AS revenue')
            ->groupBy('order_items.sku')->orderByDesc('pieces')->orderByDesc('revenue')->limit($limit)->toBase()->get();
    }

    /** @return array<string, float> */
    private function daily(string $sum): array
    {
        return $this->sales()->selectRaw("DATE(created_at) AS day, $sum AS total")->groupBy('day')->toBase()->pluck('total', 'day')->map(fn ($v) => (float) $v)->all();
    }

    private function sales(): Builder
    {
        return $this->period->apply(Order::query())->whereNotIn('orders.status', $this->excluded());
    }

    private function items(): Builder
    {
        return $this->period->apply(OrderItem::query()->join('orders', 'orders.id', '=', 'order_items.order_id'), 'orders.created_at')
            ->whereNotIn('orders.status', $this->excluded());
    }

    /** @return string[] */
    private function excluded(): array
    {
        return [OrderStatus::Cancelled->value, OrderStatus::Returned->value];
    }
}
