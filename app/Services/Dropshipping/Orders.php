<?php

namespace App\Services\Dropshipping;

use App\Enums\Dropshipping\DropshippingOrderStatus as State;
use App\Enums\OrderStatus;
use App\Jobs\Dropshipping\SendOrder;
use App\Mail\OrderShipped;
use App\Models\Dropshipping\AuditLog;
use App\Models\Dropshipping\AutomationRule;
use App\Models\Dropshipping\DropshippingOrder;
use App\Models\Dropshipping\SupplierOrder;
use App\Models\Dropshipping\SupplierProductVariant;
use App\Models\Dropshipping\SupplierSyncLog;
use App\Models\Order;
use App\Services\Dropshipping\Suppliers\QuotaException;
use App\Services\Dropshipping\Suppliers\SupplierAdapter;
use App\Services\Dropshipping\Suppliers\SupplierException;
use App\Services\Dropshipping\Suppliers\Suppliers;
use App\Services\OrderService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Narudžba kupca se dijeli na dijelove: jedan dobavljač i jedno skladište su jedan dio.
 *
 * Dvostruko slanje sprečavaju tri stvari: jedinstven zapis po narudžbi, zaključan prelaz „u redu“ => „šalje se“
 * i stalni broj zahtjeva po kojem dobavljač prepoznaje ponovljenu narudžbu.
 */
class Orders
{
    /** Minuta do sljedećeg pokušaja. Nakon zadnjeg čeka administratora. */
    private const RETRY = [2, 10, 30, 120, 360];

    /** Zahtjev je krenuo, a potvrda nije stigla: narudžba kod dobavljača možda postoji. */
    private const REQUESTED = 'poslan zahtjev';

    /** Broj zahtjeva kod CJ-a već pripada otkazanoj ili poslanoj narudžbi. */
    private const NUMBER_TAKEN = 1603003;

    /** Do ove vrijednosti robe, bez PDV-a, uvozni PDV se može platiti unaprijed (IOSS). */
    private const PREPAID_TAX_LIMIT = 150;

    /** Prepoznaje proizvode dobavljača u narudžbi. Može se pozvati više puta. */
    public function register(Order $order): void
    {
        if (! Module::isReady() || $order->status->releasesStock()) {
            return;
        }

        // Skladište proizvoda se može promijeniti, a već raspoređena stavka ne smije otići dva puta.
        $done = DropshippingOrder::where('order_id', $order->id)->pluck('lines')->flatMap(fn ($lines) => array_column($lines, 'item_id'));
        $items = $order->items()->whereNotNull('product_id')->whereNotIn('id', $done)->orderBy('id')->get();
        $variants = SupplierProductVariant::with('supplierProduct')->whereIn('product_id', $items->pluck('product_id'))->get()->keyBy('product_id');

        $items->filter(fn ($item) => isset($variants[$item->product_id]))
            ->groupBy(fn ($item) => $variants[$item->product_id]->supplierProduct->supplier_id.'|'.($variants[$item->product_id]->supplierProduct->ship_from ?? '--'))
            ->each(function (Collection $group, string $key) use ($order, $variants) {
                [$supplierId, $from] = explode('|', $key);
                $lines = $group->map(function ($item) use ($variants) {
                    $variant = $variants[$item->product_id];

                    return [
                        'id' => $variant->id, 'item_id' => $item->id, 'variant_id' => $variant->supplier_variant_id, 'product_id' => $variant->supplierProduct->supplier_product_id,
                        'sku' => $variant->sku, 'name' => $item->name, 'quantity' => (int) $item->quantity, 'cost_usd' => (float) $variant->cost_usd, 'cost' => (float) $variant->cost,
                        'revenue' => (float) $item->total,
                    ];
                })->values();

                $part = DropshippingOrder::firstOrCreate(['order_id' => $order->id, 'supplier_id' => (int) $supplierId, 'ship_from' => $from], [
                    'status' => State::AwaitingPayment, 'lines' => $lines->all(), 'revenue' => $lines->sum('revenue'),
                    'expected_cost' => round($lines->sum(fn ($line) => $line['cost'] * $line['quantity']), 2),
                ]);
                $this->advance($part);
            });
    }

    /** Plaćena narudžba ide na odobrenje, ili odmah u red kad je automatika uključena i dobavljač odobren. */
    public function advance(DropshippingOrder $part): void
    {
        $part->loadMissing(['order', 'supplier']);
        $isPaid = $part->order->paid_at !== null || ! Settings::get('require_payment');

        if ($part->status === State::AwaitingPayment && $isPaid) {
            $this->move($part, State::AwaitingPayment, ['status' => State::AwaitingApproval]);
        }

        if ($part->status === State::AwaitingApproval && AutomationRule::isOn(AutomationRule::ORDERS) && $part->supplier->is_approved && $part->supplier->is_active) {
            if ($this->move($part, State::AwaitingApproval, ['status' => State::Queued, 'retry_at' => null])) {
                SendOrder::dispatch($part->id);
            }
        }
    }

    /** Odobrenje administratora, i ponovni pokušaj nakon greške. */
    public function approve(DropshippingOrder $part, ?int $userId): void
    {
        $part->refresh();
        if ($part->order->status->releasesStock()) {
            throw ValidationException::withMessages(['status' => 'Narudžba kupca je otkazana.']);
        }
        if ($part->status === State::AwaitingPayment) {
            throw ValidationException::withMessages(['status' => 'Kupac još nije platio. Kad uplata stigne, označi narudžbu kao plaćenu.']);
        }
        if ($part->supplierOrder?->supplier_order_id !== null) {
            throw ValidationException::withMessages(['status' => 'Dobavljač već ima ovu narudžbu.']);
        }

        $isMoved = in_array($part->status, [State::AwaitingApproval, State::Failed, State::Queued], true)
            && $this->move($part, $part->status, ['status' => State::Queued, 'approved_by' => $userId, 'approved_at' => now(), 'attempts' => 0, 'retry_at' => null, 'problem' => null]);
        if (! $isMoved) {
            throw ValidationException::withMessages(['status' => 'Narudžba se upravo šalje ili je već poslana.']);
        }

        AuditLog::write('narudžba odobrena', "Narudžba {$part->order->number}");
        SendOrder::dispatch($part->id);
    }

    /** Probna narudžba kupcu ne šalje ništa. Nakon isključenja probnog načina ista se narudžba šalje stvarno. */
    public function sendForReal(DropshippingOrder $part, ?int $userId): void
    {
        if (! $part->supplierOrder?->is_sandbox || Settings::get('sandbox')) {
            throw ValidationException::withMessages(['status' => 'Prvo isključi probni način u postavkama agenta.']);
        }

        DB::transaction(function () use ($part) {
            $part->supplierOrder->delete();
            $part->update(['status' => State::AwaitingPayment, 'actual_cost' => null, 'problem' => null]);
        });
        $part->unsetRelation('supplierOrder');
        $this->advance($part);
        if ($part->status === State::AwaitingApproval) {
            $this->approve($part, $userId);
        }
    }

    /** Šalje jedan dio dobavljaču. Uspjeh se upisuje tek kad dobavljač vrati svoj broj narudžbe. */
    public function send(int $id): void
    {
        $part = DB::transaction(function () use ($id) {
            $part = DropshippingOrder::with(['order', 'supplier'])->lockForUpdate()->find($id);
            if (! $part || $part->status !== State::Queued || $part->retry_at?->isFuture()) {
                return null;
            }
            if ($part->order->status->releasesStock()) {
                $part->update(['status' => State::Cancelled]);

                return null;
            }
            // Broj zahtjeva nastaje jednom i isti je pri svakom pokušaju.
            $part->supplierOrder()->firstOrCreate([], ['request_number' => "{$part->order->number}-$part->id-".Str::lower(Str::random(6)), 'is_sandbox' => (bool) Settings::get('sandbox')]);
            $part->update(['status' => State::Sending, 'locked_at' => now(), 'attempts' => $part->attempts + 1]);

            return $part;
        });

        if (! $part) {
            return;
        }

        $request = $part->supplierOrder()->first();

        try {
            $api = Suppliers::for($part->supplier)->urgent();
            // Kad prethodni ishod nije poznat, pita se samo ponovo za istu narudžbu: nova provjera zalihe bi mogla sakriti da je već napravljena.
            if ($request->status !== self::REQUESTED) {
                $this->check($part, $api);
                $option = $this->shipping($part, $api);
                $request->update(['status' => self::REQUESTED, 'shipping_method' => $option['method'], 'is_sandbox' => (bool) Settings::get('sandbox')]);
            }

            $answer = $api->createOrder($this->address($part, $request), array_map(fn ($line) => [
                'variant_id' => $line['variant_id'], 'sku' => $line['sku'], 'quantity' => $line['quantity'], 'line_id' => (string) $line['item_id'],
            ], $part->lines));
        } catch (QuotaException $e) {
            $part->update(['status' => State::Queued, 'attempts' => $part->attempts - 1, 'retry_at' => now()->addSeconds(min(900, $e->waitSeconds)), 'problem' => $e->getMessage()]);

            return;
        } catch (SupplierException $e) {
            $this->fail($part, $request, $e);

            return;
        }

        DB::transaction(function () use ($part, $request, $answer) {
            $request->update(['supplier_order_id' => $answer['id'], 'status' => 'CREATED', 'amount_usd' => $answer['amount'], 'confirmed_at' => now(), 'checked_at' => null]);
            $part->update([
                'status' => $answer['is_paid'] ? State::Processing : State::Created, 'locked_at' => null, 'retry_at' => null, 'problem' => $answer['message'] ? Str::limit($answer['message'], 480) : null,
                'actual_cost' => $answer['amount'] !== null && ExchangeRate::rate() ? round(ExchangeRate::toShop($answer['amount']), 2) : null,
            ]);
        });
        $this->log($part, "Dobavljač je potvrdio narudžbu pod brojem {$answer['id']}".($request->is_sandbox ? ' (probni način).' : '.'));
        $this->updateShopOrder($part);

        if (! $answer['is_paid'] && ! $request->is_sandbox) {
            Notifier::admin("Plati narudžbu {$part->order->number} dobavljaču", "Dobavljač {$part->supplier->name} je primio narudžbu, ali je šalje tek kad je platiš na njegovoj stranici.");
        }
    }

    /** Kad se veza prekine usred slanja, isti zahtjev se ponavlja s istim brojem. */
    public function releaseStuck(): void
    {
        DropshippingOrder::where('status', State::Sending)->where('locked_at', '<', now()->subMinutes(15))->get()
            ->each(fn (DropshippingOrder $part) => $this->move($part, State::Sending, ['status' => State::Queued, 'retry_at' => null, 'locked_at' => null]));
    }

    /** Čita stanje kod dobavljača i prenosi ga u narudžbu kupca. */
    public function track(DropshippingOrder $part): void
    {
        $part->load(['order', 'supplier', 'supplierOrder']);
        $request = $part->supplierOrder;
        if ($request?->supplier_order_id === null || ! in_array($part->status, State::open(), true)) {
            return;
        }

        $api = Suppliers::for($part->supplier)->urgent();
        $data = $api->order($request->supplier_order_id);
        $tracking = $data['tracking_number'] && $data['state'] === 'poslana' ? rescue(fn () => $api->tracking($data['tracking_number']), null, false) : null;
        $state = $tracking['is_delivered'] ?? false ? 'isporucena' : $data['state'];
        $hadNumber = $request->tracking_number !== null;

        $request->update([
            'status' => $data['status'] ?: $request->status, 'checked_at' => now(), 'amount_usd' => $data['amount'] ?? $request->amount_usd,
            'tracking_number' => $data['tracking_number'] ?? $request->tracking_number, 'tracking_url' => $data['tracking_url'] ?? $request->tracking_url,
            'tracking_status' => isset($tracking['status']) ? Str::limit($tracking['status'], 180) : $request->tracking_status,
            'shipped_at' => $request->shipped_at ?? (in_array($state, ['poslana', 'isporucena'], true) ? now() : null),
            'delivered_at' => $request->delivered_at ?? ($state === 'isporucena' ? now() : null),
        ]);

        if ($state === 'otkazana') {
            $part->update(['status' => State::Failed, 'problem' => 'Dobavljač je otkazao narudžbu.']);
            $this->log($part, 'Dobavljač je otkazao narudžbu.', 'error');
            Notifier::admin("Dobavljač je otkazao narudžbu {$part->order->number}", 'Provjeri razlog kod dobavljača i dogovori s kupcem zamjenu ili povrat novca.');

            return;
        }

        $next = ['u_obradi' => State::Processing, 'poslana' => State::Shipped, 'isporucena' => State::Delivered][$state] ?? $part->status;
        $rank = [State::Created->value => 0, State::Processing->value => 1, State::Shipped->value => 2, State::Delivered->value => 3];
        if ($rank[$next->value] > $rank[$part->status->value]) {
            $part->update([
                'status' => $next, 'problem' => null,
                'actual_cost' => $data['amount'] !== null && ExchangeRate::rate() ? round(ExchangeRate::toShop($data['amount']), 2) : $part->actual_cost,
            ]);
            $this->log($part, 'Novi status: '.$next->getLabel().'.');
            $this->updateShopOrder($part);
        }

        if (! $hadNumber && $request->tracking_number !== null && ! $request->is_sandbox && Settings::get('notify_customer') && $part->order->email) {
            rescue(fn () => Mail::to($part->order->email)->send(new OrderShipped($part->order, $request)));
        }
    }

    /** Administrator je narudžbu napravio direktno kod dobavljača, ili je potvrda izgubljena. */
    public function link(DropshippingOrder $part, string $supplierOrderId): void
    {
        if (! in_array($part->status, [State::Failed, State::AwaitingApproval], true)) {
            throw ValidationException::withMessages(['supplier_order_id' => 'Broj se upisuje samo dok narudžba čeka odobrenje ili pregled.']);
        }
        if (SupplierOrder::where('supplier_order_id', $supplierOrderId)->where('dropshipping_order_id', '!=', $part->id)->exists()) {
            throw ValidationException::withMessages(['supplier_order_id' => 'Taj broj već pripada drugoj narudžbi.']);
        }

        // Nepostojeći broj ovdje baca grešku dobavljača.
        if (Suppliers::for($part->supplier)->urgent()->order($supplierOrderId)['status'] === '') {
            throw ValidationException::withMessages(['supplier_order_id' => 'Dobavljač nema narudžbu s tim brojem.']);
        }

        $request = $part->supplierOrder()->firstOrCreate([], ['request_number' => "{$part->order->number}-$part->id-".Str::lower(Str::random(6))]);
        $request->update(['supplier_order_id' => $supplierOrderId, 'confirmed_at' => now(), 'is_sandbox' => false, 'checked_at' => null]);
        $part->update(['status' => State::Created, 'problem' => null]);
        AuditLog::write('narudžba povezana', "Narudžba {$part->order->number}", ['broj kod dobavljača' => $supplierOrderId]);
        $this->track($part);
    }

    /** Kupac je odustao. Dio koji dobavljač već ima mora se otkazati i kod njega. */
    public function cancel(Order $order): void
    {
        foreach (DropshippingOrder::where('order_id', $order->id)->with('supplierOrder')->get() as $part) {
            $isUnknown = $part->supplierOrder?->status === self::REQUESTED;

            if (($part->status->isBeforeSupplier() || $part->status === State::Failed) && ! $isUnknown && $part->supplierOrder?->supplier_order_id === null) {
                $this->move($part, $part->status, ['status' => State::Cancelled, 'problem' => null]);
            } elseif (! in_array($part->status, [State::Cancelled, State::Delivered], true)) {
                $part->update(['problem' => 'Kupac je otkazao. Otkaži narudžbu i kod dobavljača.']);
                $this->log($part, 'Kupac je otkazao, a dobavljač narudžbu već ima.', 'warning');
                Notifier::admin("Otkaži narudžbu $order->number i kod dobavljača", 'Narudžba je u webshopu otkazana, ali ju je dobavljač već primio ili je slanje u toku.');
            }
        }
    }

    /** Otkazana narudžba je ponovo aktivna. */
    public function reopen(Order $order): void
    {
        DropshippingOrder::where('order_id', $order->id)->where('status', State::Cancelled)->update(['status' => State::AwaitingPayment, 'attempts' => 0]);
        DropshippingOrder::where('order_id', $order->id)->where('status', State::AwaitingPayment)->get()->each(fn (DropshippingOrder $part) => $this->advance($part));
        $this->register($order);
    }

    /** Narudžba koju dobavljač ima ne smije nestati iz evidencije. */
    public function assertCanDelete(Order $order): void
    {
        $isSent = DropshippingOrder::where('order_id', $order->id)->where(fn ($q) => $q->where('status', State::Sending)
            ->orWhereHas('supplierOrder', fn ($q) => $q->where('is_sandbox', false)->where(fn ($q) => $q->whereNotNull('supplier_order_id')->orWhere('status', self::REQUESTED))))->exists();

        if ($isSent) {
            throw ValidationException::withMessages(['status' => 'Ova narudžba je poslana dobavljaču, pa se ne može obrisati.']);
        }
    }

    /** Stvarna zaliha i cijena neposredno prije narudžbe. */
    private function check(DropshippingOrder $part, SupplierAdapter $api): void
    {
        $limit = 1 + (float) Settings::get('max_cost_increase') / 100;
        $products = [];

        if ($this->isImport($part) && Settings::get('prepay_import_tax') && $part->revenue / (1 + Settings::get('vat_percent') / 100) > self::PREPAID_TAX_LIMIT) {
            throw new SupplierException('Pošiljka izvan EU vrijedi više od 150 € bez PDV-a, pa bi kupac plaćao uvozni PDV i carinu pri preuzimanju. Dogovori se s kupcem i dobavljačem, pa narudžbu napravi na stranici dobavljača i ovdje upiši njen broj.');
        }

        foreach ($part->lines as $line) {
            $product = $products[$line['product_id']] ??= $api->product($line['product_id']);
            $variant = collect($product['variants'])->firstWhere('id', $line['variant_id']);
            $stock = $variant['inventory'][$part->ship_from]['total'] ?? 0;

            if (! $product['is_on_sale'] || ! $variant) {
                throw new SupplierException("Dobavljač više ne prodaje {$line['sku']}.");
            }
            if ($stock < $line['quantity']) {
                throw new SupplierException("Dobavljač nema dovoljno {$line['sku']}: ima $stock, treba {$line['quantity']}.");
            }
            if ($variant['cost'] > $line['cost_usd'] * $limit + 0.005) {
                throw new SupplierException("Nabavna cijena za {$line['sku']} je porasla s {$line['cost_usd']} na {$variant['cost']} USD.");
            }
        }
    }

    private function shipping(DropshippingOrder $part, SupplierAdapter $api): array
    {
        $lines = array_map(fn ($line) => ['variant_id' => $line['variant_id'], 'quantity' => $line['quantity']], $part->lines);
        $option = Catalog::chooseShipping($api->shipping($lines, $part->ship_from, Settings::get('country'), $part->order->postal_code));

        return $option ?? throw new SupplierException('Dobavljač ne nudi dostavu na ovu adresu u dozvoljenom roku.');
    }

    /** Roba iz skladišta izvan EU prolazi carinu. */
    private function isImport(DropshippingOrder $part): bool
    {
        return ! in_array($part->ship_from, config('dropshipping.eu'), true) && in_array(Settings::get('country'), config('dropshipping.eu'), true);
    }

    private function address(DropshippingOrder $part, SupplierOrder $request): array
    {
        $order = $part->order;

        return [
            'number' => $request->request_number, 'name' => $order->name, 'phone' => $order->phone, 'email' => $order->email,
            'address' => $order->address, 'city' => $order->city, 'postal_code' => $order->postal_code,
            'country' => Settings::get('country'), 'country_name' => \Locale::getDisplayRegion('-'.Settings::get('country'), 'en'),
            'from' => $part->ship_from, 'method' => $request->shipping_method, 'note' => $order->note,
            'sandbox' => $request->is_sandbox, 'pay' => (bool) Settings::get('pay_from_balance'), 'amount' => (float) $part->expected_cost,
            'prepay_tax' => $this->isImport($part) ? (bool) Settings::get('prepay_import_tax') : null,
        ];
    }

    private function fail(DropshippingOrder $part, SupplierOrder $request, SupplierException $e): void
    {
        $minutes = $e->isRetryable ? (self::RETRY[$part->attempts - 1] ?? null) : null;

        if ($minutes !== null) {
            $part->update(['status' => State::Queued, 'locked_at' => null, 'retry_at' => now()->addMinutes($minutes), 'problem' => Str::limit($e->getMessage(), 480)]);
            $this->log($part, "Pokušaj $part->attempts nije uspio, ponavlja se za $minutes min: {$e->getMessage()}", 'warning');

            return;
        }

        // Dobavljač je jasno odbio, dakle narudžbe nema i sljedeći pokušaj opet provjerava zalihu.
        if (! $e->isRetryable && $e->supplierCode !== self::NUMBER_TAKEN) {
            $request->update(['status' => null]);
        }
        $message = $e->supplierCode === self::NUMBER_TAKEN
            ? "Dobavljač već ima narudžbu s brojem $request->request_number. Pronađi je kod dobavljača i upiši njen broj ovdje." : $e->getMessage();
        $part->update(['status' => State::Failed, 'locked_at' => null, 'problem' => Str::limit($message, 480)]);
        $this->log($part, $message, 'error');
        Notifier::admin("Narudžba {$part->order->number} nije poslana dobavljaču", $message);
    }

    /** Status narudžbe kupca mijenja se samo kad su svi njeni proizvodi kod dobavljača. Probne narudžbe ga ne mijenjaju. */
    private function updateShopOrder(DropshippingOrder $part): void
    {
        $order = $part->order->refresh();
        $parts = DropshippingOrder::with('supplierOrder')->where('order_id', $order->id)->get();
        $sent = $parts->flatMap(fn (DropshippingOrder $p) => array_column($p->lines, 'item_id'));

        if ($order->status->releasesStock() || $parts->contains(fn ($p) => $p->supplierOrder?->is_sandbox) || $order->items()->whereNotIn('id', $sent)->exists()) {
            return;
        }

        $is = fn (State ...$states) => $parts->every(fn ($p) => in_array($p->status, $states, true));
        $to = match (true) {
            $is(State::Delivered) => OrderStatus::Delivered,
            $is(State::Shipped, State::Delivered) => OrderStatus::Shipped,
            $is(State::Created, State::Processing, State::Shipped, State::Delivered) => OrderStatus::Processing,
            default => null,
        };
        $rank = [OrderStatus::New->value => 0, OrderStatus::Confirmed->value => 1, OrderStatus::Processing->value => 2, OrderStatus::Shipped->value => 3, OrderStatus::Delivered->value => 4];

        if ($to && $rank[$to->value] > $rank[$order->status->value]) {
            app(OrderService::class)->changeStatus($order, $to);
        }
    }

    /** Promjena uspijeva samo ako je stanje u bazi još uvijek ono od kojeg polazimo. */
    private function move(DropshippingOrder $part, State $from, array $values): bool
    {
        $isMoved = DropshippingOrder::whereKey($part->id)->where('status', $from)->update($values + ['updated_at' => now()]) === 1;
        $part->refresh();

        return $isMoved;
    }

    private function log(DropshippingOrder $part, string $message, string $level = 'info'): void
    {
        SupplierSyncLog::write('narudzba', "Narudžba {$part->order->number}: $message", $level, $part->supplier_id);
    }
}
