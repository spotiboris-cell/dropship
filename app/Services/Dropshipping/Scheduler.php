<?php

namespace App\Services\Dropshipping;

use App\Enums\Dropshipping\DropshippingOrderStatus as State;
use App\Enums\Dropshipping\SupplierProductStatus;
use App\Enums\OrderStatus;
use App\Jobs\Dropshipping\OptimizeProduct;
use App\Jobs\Dropshipping\PublishProduct;
use App\Jobs\Dropshipping\SendOrder;
use App\Jobs\Dropshipping\SupplierJob;
use App\Jobs\Dropshipping\SyncProduct;
use App\Jobs\Dropshipping\TrackOrder;
use App\Models\Dropshipping\AuditLog;
use App\Models\Dropshipping\AutomationRule;
use App\Models\Dropshipping\DropshippingOrder;
use App\Models\Dropshipping\ProductAiOptimization;
use App\Models\Dropshipping\ProductSyncLog;
use App\Models\Dropshipping\Supplier;
use App\Models\Dropshipping\SupplierCategory;
use App\Models\Dropshipping\SupplierImport;
use App\Models\Dropshipping\SupplierProduct;
use App\Models\Dropshipping\SupplierSyncLog;
use App\Models\Order;
use App\Services\Dropshipping\Suppliers\Suppliers;
use App\Services\OrderService;
use App\Services\Payments;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Svake minute odlučuje šta treba uraditi i dodaje poslove u red. Sam ne razgovara dugo ni s jednim servisom. */
class Scheduler
{
    public const LAST_RUN = 'dropshipping-zadnji-rad';

    public function tick(): void
    {
        Cache::forever(self::LAST_RUN, now()->toIso8601String());

        // Jedan neuspjeh ne smije zaustaviti ostalo.
        foreach (['orders', 'tracking', 'sync', 'reprice', 'optimize', 'publish', 'daily'] as $task) {
            try {
                $this->$task();
            } catch (Throwable $e) {
                report($e);
                rescue(fn () => SupplierSyncLog::write('sistem', "Zadatak „{$task}“ nije uspio: {$e->getMessage()}", 'error'));
            }
        }
    }

    public static function isRunning(): bool
    {
        $last = Cache::get(self::LAST_RUN);

        return $last !== null && now()->parse($last)->gt(now()->subMinutes(10));
    }

    private function orders(): void
    {
        $orders = app(Orders::class);
        $orders->releaseStuck();

        // Narudžbe koje su ostale bez zapisa, npr. zbog prekida odmah poslije kupovine.
        Order::where('created_at', '>', now()->subDays(7))->whereNotIn('status', [OrderStatus::Cancelled, OrderStatus::Returned])->doesntHave('dropshippingOrders')
            ->whereHas('items', fn ($q) => $q->whereIn('product_id', DB::table('supplier_product_variants')->whereNotNull('product_id')->select('product_id')))
            ->limit(50)->get()->each(fn (Order $order) => $orders->register($order));

        DropshippingOrder::whereIn('status', [State::AwaitingPayment, State::AwaitingApproval])->whereHas('order', fn ($q) => $q->whereNotIn('status', [OrderStatus::Cancelled, OrderStatus::Returned]))
            ->with(['order', 'supplier'])->limit(200)->get()->each(fn (DropshippingOrder $part) => $orders->advance($part));

        // Slanje samo provjerava stanje u bazi, pa dvostruki posao u redu ne može napraviti dvije narudžbe.
        DropshippingOrder::where('status', State::Queued)->where('updated_at', '<', now()->subMinute())
            ->where(fn ($q) => $q->whereNull('retry_at')->orWhere('retry_at', '<=', now()))->pluck('id')
            ->each(fn (int $id) => $this->isQueued(SupplierJob::URGENT, 100) ?: SendOrder::dispatch($id));

        $this->cancelAbandoned();
    }

    /** Kartica koja nije plaćena ni poslije jednog dana ne smije dalje držati robu. */
    private function cancelAbandoned(): void
    {
        Order::where('payment_method', Payments::CARD)->whereNull('paid_at')->where('status', OrderStatus::New)->where('created_at', '<', now()->subDay())->limit(20)->get()
            ->each(function (Order $order) {
                // Bez odgovora Stripea ne znamo da li je plaćeno, pa se narudžba ne dira.
                app(Payments::class)->check($order);
                if ($order->refresh()->paid_at === null) {
                    app(OrderService::class)->changeStatus($order, OrderStatus::Cancelled);
                    $order->update(['admin_note' => trim("$order->admin_note\nOtkazano automatski: kartica nije plaćena u roku od 24 sata.")]);
                }
            });
    }

    private function tracking(): void
    {
        if (! AutomationRule::isOn(AutomationRule::TRACKING)) {
            return;
        }

        DropshippingOrder::whereIn('status', State::open())
            ->whereHas('supplierOrder', fn ($q) => $q->whereNotNull('supplier_order_id')->where(fn ($q) => $q->whereNull('checked_at')->orWhere('checked_at', '<', now()->subHour())))
            ->orderBy('id')->limit(30)->pluck('id')->each(fn (int $id) => TrackOrder::dispatch($id));
        $this->ran(AutomationRule::TRACKING);
    }

    /** Prvo proizvodi za koje je dobavljač javio promjenu, zatim objavljeni koji najduže nisu provjereni. */
    private function sync(): void
    {
        if (! AutomationRule::isOn(AutomationRule::SYNC_STOCK) || $this->isQueued(SupplierJob::SYNC, 100)) {
            return;
        }

        $isImporting = SupplierImport::whereIn('status', [SupplierImport::WAITING, SupplierImport::RUNNING])->exists();

        foreach (Supplier::where('is_active', true)->where('status', Supplier::CONNECTED)->get() as $supplier) {
            $limit = Suppliers::for($supplier)->syncPerMinute($isImporting);
            $live = [SupplierProductStatus::Published, SupplierProductStatus::Paused];

            $ids = $supplier->products()->where(fn ($q) => $q->whereNull('synced_at')->orWhere(fn ($q) => $q->whereIn('status', $live)->where('synced_at', '<', now()->subMinutes((int) Settings::get('sync_interval')))))
                ->orderByRaw('synced_at IS NULL DESC')->orderBy('synced_at')->limit($limit)->pluck('id');

            // Neobjavljeni i povučeni proizvodi se provjeravaju sedmično, i to samo kad ima slobodne kvote.
            if (! $isImporting && $ids->count() < $limit) {
                $ids = $ids->concat($supplier->products()->whereNotIn('status', $live)->where('synced_at', '<', now()->subWeek())->orderBy('synced_at')->limit($limit - $ids->count())->pluck('id'));
            }

            $ids->unique()->each(fn (int $id) => SyncProduct::dispatch($id));
        }
        $this->ran(AutomationRule::SYNC_STOCK);
    }

    /** Nove cijene poslije promjene kursa ili pravila. Ovo ne troši kvotu dobavljača. */
    private function reprice(): void
    {
        if (! AutomationRule::isOn(AutomationRule::PRICING)) {
            return;
        }

        $catalog = app(Catalog::class);
        $started = microtime(true);
        foreach (SupplierProduct::where('needs_reprice', true)->when(! AutomationRule::isOn(AutomationRule::SYNC_PRICES), fn ($q) => $q->where('status', '!=', SupplierProductStatus::Published))->orderByRaw("status = 'objavljen' DESC")->limit(500)->cursor() as $product) {
            $catalog->reprice($product);
            if (microtime(true) - $started > 15) {
                break;
            }
        }
        $this->ran(AutomationRule::PRICING);
    }

    private function optimize(): void
    {
        if (! AutomationRule::isOn(AutomationRule::AI) || ! AiOptimizer::isConfigured()) {
            return;
        }

        $today = ProductAiOptimization::where('created_at', '>=', today())->count();
        $left = min(20, (int) Settings::get('ai_daily_limit') - $today, 20 - ProductAiOptimization::where('status', ProductAiOptimization::WAITING)->count());

        // Proizvod za koji već postoji prijedlog čeka administratora, a ne novi račun.
        SupplierProduct::where('status', SupplierProductStatus::Imported)->whereNull('name')->where('stock', '>', 0)->whereNull('problem')->whereNull('duplicate_of_id')->doesntHave('optimizations')
            ->orderBy('id')->limit(max(0, $left))->get()->each(function (SupplierProduct $product) {
                OptimizeProduct::dispatch($product->optimizations()->create(['status' => ProductAiOptimization::WAITING])->id, true);
            });
        $this->ran(AutomationRule::AI);
    }

    private function publish(): void
    {
        if (! AutomationRule::isOn(AutomationRule::PUBLISH)) {
            return;
        }

        $left = (int) Settings::get('max_new_per_day') - SupplierProduct::where('published_at', '>=', today())->count();
        if ($left < 1 || $this->isQueued(SupplierJob::SYNC, 60)) {
            return;
        }

        $publisher = app(Publisher::class);
        SupplierProduct::with(['supplierCategory', 'variants'])->where('status', SupplierProductStatus::Imported)->whereNotNull('name')->whereNotNull('price_min')->where('stock', '>', 0)->whereNull('problem')
            ->whereNull('duplicate_of_id')->where('margin_min', '>=', Settings::get('min_margin'))
            ->where(fn ($q) => $q->whereNotNull('category_id')->orWhereHas('supplierCategory', fn ($q) => $q->whereNotNull('category_id')))
            ->orderBy('id')->limit(200)->get()
            ->filter(fn (SupplierProduct $product) => $publisher->blockers($product) === [] && Automation::violations($product) === [])
            ->take(min(10, $left))->each(fn (SupplierProduct $product) => PublishProduct::dispatch($product->id, true));
        $this->ran(AutomationRule::PUBLISH);
    }

    private function daily(): void
    {
        if (! Cache::add('dropshipping-dnevno-'.today()->toDateString(), true, 90000)) {
            return;
        }

        if (Settings::get('usd_rate_auto')) {
            ExchangeRate::refresh();
        }

        foreach ([ProductSyncLog::class, SupplierSyncLog::class, AuditLog::class] as $log) {
            // U dijelovima, da brisanje ne zaključa tabelu.
            do {
                $deleted = $log::where('created_at', '<', now()->subDays(config('dropshipping.keep_logs')))->limit(5000)->delete();
            } while ($deleted === 5000);
        }

        app(Backup::class)->run();
        $this->import();
        $this->subscribe();
    }

    private function import(): void
    {
        if (! AutomationRule::isOn(AutomationRule::IMPORT) || SupplierImport::whereIn('status', [SupplierImport::WAITING, SupplierImport::RUNNING])->exists()) {
            return;
        }

        foreach (Supplier::where('is_active', true)->where('status', Supplier::CONNECTED)->get() as $supplier) {
            $allowed = $supplier->categories()->where('rule', SupplierCategory::ALLOWED)->pluck('external_id')->all();
            $filters = (array) Settings::get('auto_import_filters') + ['newest' => true];
            $filters['categories'] = ($filters['categories'] ?? []) ?: $allowed;
            $filters['countries'] = ($filters['countries'] ?? []) ?: (Settings::get('only_eu') ? array_values(array_intersect(Suppliers::for($supplier)->warehouses(), config('dropshipping.eu'))) : []);
            $filters += ['cost_from' => Settings::get('cost_from'), 'cost_to' => Settings::get('cost_to')];
            app(Importer::class)->start($supplier, $filters, (int) Settings::get('max_new_per_day'), isAutomatic: true);
        }
        $this->ran(AutomationRule::IMPORT);
    }

    /** Dobavljač javlja promjene samo za prijavljene proizvode, a prijava traje 30 dana. */
    private function subscribe(): void
    {
        foreach (Supplier::where('is_active', true)->where('status', Supplier::CONNECTED)->whereNotNull('webhook_at')->get() as $supplier) {
            $supplier->products()->where('status', SupplierProductStatus::Published)->where(fn ($q) => $q->whereNull('subscribed_at')->orWhere('subscribed_at', '<', now()->subDays(25)))
                ->select(['id', 'supplier_product_id'])->limit(3000)->get()->chunk(100)->each(function ($chunk) use ($supplier) {
                    Suppliers::for($supplier)->subscribe($chunk->pluck('supplier_product_id')->all());
                    SupplierProduct::whereKey($chunk->pluck('id'))->update(['subscribed_at' => now()]);
                });
        }
    }

    private function isQueued(string $queue, int $limit): bool
    {
        return DB::table(config('queue.connections.dropshipping.table'))->where('queue', $queue)->count() >= $limit;
    }

    private function ran(string $key): void
    {
        AutomationRule::where('key', $key)->update(['last_run_at' => now()]);
    }
}
