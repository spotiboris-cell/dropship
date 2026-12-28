<?php

namespace App\Services\Dropshipping;

use App\Enums\Dropshipping\DropshippingOrderStatus as State;
use App\Enums\Dropshipping\SupplierProductStatus;
use App\Enums\OrderStatus;
use App\Models\Category;
use App\Models\Dropshipping\DropshippingOrder;
use App\Models\Dropshipping\Supplier;
use App\Models\Dropshipping\SupplierProduct;
use App\Models\Dropshipping\SupplierProductVariant;
use App\Support\Period;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Brojevi za dashboard agenta. Probne, otkazane i vraćene narudžbe se ne računaju. */
class Report
{
    /** @return array<string, int> */
    public function products(): array
    {
        $rows = SupplierProduct::toBase()->selectRaw("COUNT(*) AS total, COALESCE(SUM(status = 'objavljen' AND stock > 0), 0) AS active, COALESCE(SUM(status IN ('objavljen', 'pauziran') AND stock = 0), 0) AS empty, COALESCE(SUM(needs_reprice), 0) AS reprice")->first();

        return ['total' => (int) $rows->total, 'active' => (int) $rows->active, 'empty' => (int) $rows->empty, 'reprice' => (int) $rows->reprice, 'sync' => $this->due()->count()];
    }

    /** Objavljeni proizvodi kojima je istekao interval provjere. */
    public function due(): Builder
    {
        return SupplierProduct::query()->where(fn ($q) => $q->whereNull('synced_at')->orWhere(fn ($q) => $q->whereIn('status', [SupplierProductStatus::Published, SupplierProductStatus::Paused])->where('synced_at', '<', now()->subMinutes((int) Settings::get('sync_interval')))));
    }

    /** @return array{suppliers: int, orders: int, waiting: int, failed: int} */
    public function orders(Period $period): array
    {
        return [
            'suppliers' => Supplier::where('is_active', true)->count(),
            'orders' => $this->sales($period)->count(),
            'waiting' => DropshippingOrder::whereIn('status', State::waiting())->count(),
            'failed' => DropshippingOrder::where('status', State::Failed)->count(),
        ];
    }

    /**
     * Bruto je prodaja bez PDV-a manje nabava i dostava. Neto još oduzima naknadu za plaćanje.
     *
     * @return array{revenue: float, gross: float, net: float}
     */
    public function profit(Period $period): array
    {
        $sums = $this->sales($period)->toBase()->selectRaw('COUNT(*) AS parts, COALESCE(SUM(revenue), 0) AS revenue, COALESCE(SUM(COALESCE(actual_cost, expected_cost)), 0) AS cost')->first();
        $revenue = (float) $sums->revenue;
        $gross = $revenue / (1 + (float) Settings::get('vat_percent') / 100) - (float) $sums->cost;
        $fees = $revenue * (float) Settings::get('payment_percent') / 100 + $sums->parts * (float) Settings::get('payment_fixed');

        return ['revenue' => $revenue, 'gross' => round($gross, 2), 'net' => round($gross - $fees, 2)];
    }

    /** @return array<string, float> */
    public function dailyImports(Period $period): array
    {
        return $period->group($period->apply(SupplierProduct::query())->toBase()->selectRaw('DATE(created_at) AS day, COUNT(*) AS total')->groupBy('day')->pluck('total', 'day')->map(fn ($v) => (float) $v)->all());
    }

    /** @return array<string, float> */
    public function dailyRevenue(Period $period): array
    {
        return $period->group($this->sales($period)->toBase()->selectRaw('DATE(created_at) AS day, SUM(revenue) AS total')->groupBy('day')->pluck('total', 'day')->map(fn ($v) => (float) $v)->all());
    }

    /** @return Collection<string, float> kategorija webshopa => zarada */
    public function categories(Period $period): Collection
    {
        $lines = $this->lines($period);
        $products = SupplierProductVariant::with('supplierProduct.supplierCategory')->whereKey($lines->pluck('id')->unique())->get()->keyBy('id');
        $names = Category::pluck('name', 'id');

        return $lines->groupBy(fn (array $line) => $names[$products[$line['id']]?->supplierProduct->shopCategoryId() ?? 0] ?? 'Bez kategorije')
            ->map(fn (Collection $group) => round($group->sum('profit'), 2))->sortDesc()->take(8);
    }

    /** @return Collection<string, int> naziv => prodano komada */
    public function bestSellers(Period $period): Collection
    {
        return $this->lines($period)->groupBy('sku')->mapWithKeys(fn (Collection $group) => [$group->last()['name'] => (int) $group->sum('quantity')])->sortDesc()->take(8);
    }

    private function lines(Period $period): Collection
    {
        $vat = 1 + (float) Settings::get('vat_percent') / 100;
        $fee = (float) Settings::get('payment_percent') / 100;

        return $this->sales($period)->pluck('lines')->flatten(1)->map(fn (array $line) => $line + ['profit' => $line['revenue'] / $vat - $line['revenue'] * $fee - $line['cost'] * $line['quantity']]);
    }

    private function sales(Period $period): Builder
    {
        return $period->apply(DropshippingOrder::query())
            ->whereHas('order', fn ($q) => $q->whereNotIn('status', [OrderStatus::Cancelled, OrderStatus::Returned]))
            ->where('status', '!=', State::Cancelled)->whereDoesntHave('supplierOrder', fn ($q) => $q->where('is_sandbox', true));
    }
}
