<?php

namespace App\Jobs\Dropshipping;

use App\Services\Dropshipping\Orders;
use Throwable;

/** Ponavljanje i zaštitu od dvostrukog slanja vodi klasa Orders, a ne red poslova. */
class SendOrder extends SupplierJob
{
    public function __construct(public int $orderId)
    {
        $this->toQueue(self::URGENT);
    }

    protected function work(): void
    {
        app(Orders::class)->send($this->orderId);
    }

    protected function giveUp(Throwable $e): void
    {
        report($e);
    }
}
