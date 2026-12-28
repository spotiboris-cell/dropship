<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\StockMovement;
use App\Services\Dropshipping\Module;
use App\Services\Dropshipping\Orders;
use App\Support\Shop;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderService
{
    /**
     * Sprema narudžbu i skida robu sa zalihe u jednoj transakciji.
     *
     * @param  array{name: string, phone: string, email: ?string, address: string, postal_code: string, city: string, note: ?string, payment_method?: ?string}  $data
     * @param  array<int, int>  $quantities
     */
    public function place(array $data, array $quantities, string $token): Order
    {
        $order = DB::transaction(function () use ($data, $quantities, $token) {
            ksort($quantities);

            // Zaključani redovi: dva kupca ne mogu kupiti isti posljednji komad.
            $products = Product::whereKey(array_keys($quantities))->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            if ($existing = Order::where('checkout_token', $token)->first()) {
                return $existing;
            }

            $this->assertAvailable($products, $quantities);

            $subtotal = round($products->sum(fn (Product $p) => (float) $p->currentPrice() * $quantities[$p->id]), 2);
            $delivery = Shop::deliveryFor($subtotal);
            $contact = collect($data)->except(['note', 'payment_method'])->all();

            $order = Order::create($contact + [
                'checkout_token' => $token,
                'customer_id' => Customer::create($contact)->id,
                'status' => OrderStatus::New,
                'note' => $data['note'] ?? null,
                // Dok nadogradnja baze nije završena, kolone još nema.
                ...(Module::isReady() ? ['payment_method' => $data['payment_method'] ?? null] : []),
                'subtotal' => $subtotal,
                'delivery_fee' => $delivery,
                'total' => $subtotal + $delivery,
            ]);
            $order->update(['number' => (string) (1000 + $order->id)]);

            foreach ($products as $product) {
                $quantity = $quantities[$product->id];

                $order->items()->create([
                    'product_id' => $product->id,
                    'name' => $product->name,
                    'sku' => $product->sku,
                    'price' => $product->currentPrice(),
                    'quantity' => $quantity,
                    'total' => round((float) $product->currentPrice() * $quantity, 2),
                ]);

                $this->moveStock($product, -$quantity, 'narudžba', $order);
                $product->increment('sold_count', $quantity);
            }

            $order->history()->create(['to' => OrderStatus::New]);

            return $order;
        }, attempts: 3);

        // Greška agenta ne smije poništiti narudžbu. Propuštenu narudžbu poslije pronalazi shop:dropshipping.
        rescue(fn () => app(Orders::class)->register($order));

        return $order;
    }

    public function changeStatus(Order $order, OrderStatus $to, ?int $userId = null): void
    {
        DB::transaction(function () use ($order, $to, $userId) {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $from = $order->status;

            if ($from === $to) {
                return;
            }

            if ($from->releasesStock() !== $to->releasesStock()) {
                $this->restock($order, $to->releasesStock() ? 1 : -1, $userId);
            }

            $order->update(['status' => $to]);
            $order->history()->create(['from' => $from, 'to' => $to, 'user_id' => $userId]);
        });

        $order->refresh();
    }

    /** Trajno briše narudžbu i podatke kupca iz nje. Roba koja još nije vraćena ide nazad na zalihu. */
    public function delete(Order $order, ?int $userId = null): void
    {
        DB::transaction(function () use ($order, $userId) {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! $order->status->canBeDeleted()) {
                throw ValidationException::withMessages([
                    'status' => 'Poslana i isporučena narudžba se ne briše. Ako je ipak treba obrisati, prvo je označi kao otkazanu.',
                ]);
            }

            if (! $order->status->releasesStock()) {
                $this->restock($order, 1, $userId);
            }

            $customer = $order->customer;
            $order->delete();

            if ($customer && Order::where('customer_id', $customer->id)->doesntExist()) {
                $customer->delete();
            }
        });
    }

    private function restock(Order $order, int $direction, ?int $userId): void
    {
        $items = $order->items()->whereNotNull('product_id')->get();
        $products = Product::whereKey($items->pluck('product_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');

        foreach ($items as $item) {
            $product = $products[$item->product_id];

            if ($direction < 0 && $product->stock < $item->quantity) {
                throw ValidationException::withMessages([
                    'status' => "Na zalihi nema dovoljno: {$product->name}.",
                ]);
            }

            $this->moveStock($product, $direction * $item->quantity, $direction > 0 ? 'vraćeno na zalihu' : 'narudžba ponovno aktivna', $order, $userId);
            $product->increment('sold_count', max(-$product->sold_count, -$direction * $item->quantity));
        }
    }

    private function moveStock(Product $product, int $change, string $reason, Order $order, ?int $userId = null): void
    {
        $product->update(['stock' => $product->stock + $change]);

        StockMovement::create([
            'product_id' => $product->id,
            'order_id' => $order->id,
            'user_id' => $userId,
            'change' => $change,
            'stock_after' => $product->stock,
            'reason' => $reason,
        ]);
    }

    private function assertAvailable($products, array $quantities): void
    {
        if ($quantities === []) {
            throw ValidationException::withMessages(['cart' => 'Košarica je prazna.']);
        }

        foreach ($quantities as $id => $quantity) {
            $product = $products[$id] ?? null;

            if (! $product || ! $product->isAvailable()) {
                throw ValidationException::withMessages(['cart' => ($product?->name ?? 'Jedan proizvod').' više nije dostupan. Ukloni ga iz košarice.']);
            }

            if ($product->stock < $quantity) {
                throw ValidationException::withMessages(['cart' => "{$product->name}: na zalihi je još {$product->stock} kom."]);
            }
        }
    }
}
