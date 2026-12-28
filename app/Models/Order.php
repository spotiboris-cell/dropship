<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Models\Dropshipping\DropshippingOrder;
use App\Services\Dropshipping\Module;
use App\Services\Dropshipping\Orders;
use App\Services\Payments;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Order extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'subtotal' => 'decimal:2',
            'delivery_fee' => 'decimal:2',
            'total' => 'decimal:2',
            'paid_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Dijelovi koje šalje dobavljač prate narudžbu, ma odakle promjena došla.
        static::updated(function (Order $order) {
            if (! $order->wasChanged('status') || ! Module::isReady()) {
                return;
            }

            $from = $order->getOriginal('status');
            if ($order->status === OrderStatus::Cancelled) {
                DB::afterCommit(fn () => rescue(fn () => app(Orders::class)->cancel($order)));
            } elseif ($from instanceof OrderStatus && $from->releasesStock() && ! $order->status->releasesStock()) {
                DB::afterCommit(fn () => rescue(fn () => app(Orders::class)->reopen($order)));
            }
        });
        static::deleting(fn (Order $order) => Module::isReady() ? app(Orders::class)->assertCanDelete($order) : null);
    }

    public function dropshippingOrders(): HasMany
    {
        return $this->hasMany(DropshippingOrder::class);
    }

    /** Plaća se unaprijed, a novac još nije stigao. */
    public function awaitsPayment(): bool
    {
        return in_array($this->payment_method, [Payments::CARD, Payments::BANK], true) && $this->paid_at === null && ! $this->status->releasesStock();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function history(): HasMany
    {
        return $this->hasMany(OrderStatusChange::class)->with('user')->latest('id');
    }
}
