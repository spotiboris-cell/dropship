<?php

namespace App\Jobs\Dropshipping;

use App\Models\Dropshipping\DropshippingOrder;
use App\Services\Dropshipping\Orders;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Throwable;

class TrackOrder extends SupplierJob implements ShouldBeUnique
{
    public int $uniqueFor = 3600;

    public function __construct(public int $orderId)
    {
        $this->toQueue(self::URGENT);
    }

    public function uniqueId(): string
    {
        return (string) $this->orderId;
    }

    protected function work(): void
    {
        if ($part = DropshippingOrder::find($this->orderId)) {
            app(Orders::class)->track($part);
        }
    }

    protected function giveUp(Throwable $e): void
    {
        $part = DropshippingOrder::with(['order', 'supplierOrder'])->find($this->orderId);
        // Sljedeća provjera je tek za sat, da jedna pokvarena narudžba ne troši kvotu.
        $part?->supplierOrder?->update(['checked_at' => now()]);
        $this->log('narudzba', "Status narudžbe {$part?->order->number} nije pročitan: {$e->getMessage()}", 'warning', $part?->supplier_id);
    }
}
