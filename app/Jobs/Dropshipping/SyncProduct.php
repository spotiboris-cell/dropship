<?php

namespace App\Jobs\Dropshipping;

use App\Models\Dropshipping\SupplierProduct;
use App\Services\Dropshipping\Catalog;
use App\Services\Dropshipping\Suppliers\Suppliers;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Throwable;

class SyncProduct extends SupplierJob implements ShouldBeUnique
{
    public int $uniqueFor = 3600;

    public function __construct(public int $productId)
    {
        $this->toQueue(self::SYNC);
    }

    public function uniqueId(): string
    {
        return (string) $this->productId;
    }

    protected function work(): void
    {
        $product = SupplierProduct::with('supplier')->find($this->productId);

        if ($product) {
            app(Catalog::class)->sync($product, Suppliers::for($product->supplier));
        }
    }

    /** Proizvod čiju zalihu ne možemo provjeriti ne treba ostati u prodaji zauvijek. */
    protected function giveUp(Throwable $e): void
    {
        $product = SupplierProduct::find($this->productId);
        $product?->update(['synced_at' => now(), 'sync_failures' => min(200, $product->sync_failures + 1)]);
        $this->log('sinkronizacija', "$product?->sku nije provjeren: {$e->getMessage()}", 'error', $product?->supplier_id);

        if ($product?->isPublished() && $product->sync_failures >= 5) {
            app(Catalog::class)->suspend($product, 'Zaliha se ne može provjeriti kod dobavljača.');
        }
    }
}
