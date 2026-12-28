<?php

namespace App\Jobs\Dropshipping;

use App\Enums\Dropshipping\SupplierProductStatus;
use App\Models\Dropshipping\SupplierProduct;
use App\Services\Dropshipping\Automation;
use App\Services\Dropshipping\Catalog;
use App\Services\Dropshipping\Publisher;
use App\Services\Dropshipping\Suppliers\Suppliers;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Throwable;

/** Neposredno prije objave provjerava stvarnu zalihu, trošak i dostavu. */
class PublishProduct extends SupplierJob implements ShouldBeUnique
{
    public int $uniqueFor = 3600;

    public function __construct(public int $productId, public bool $isAutomatic = false)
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
        if (! $product || $product->isPublished()) {
            return;
        }

        $catalog = app(Catalog::class);
        $publisher = app(Publisher::class);
        $api = Suppliers::for($product->supplier);

        if ($product->synced_at === null || $product->synced_at->lt(now()->subHours(6))) {
            $catalog->sync($product, $api);
        }
        $catalog->prepare($product->refresh(), $api);

        $reasons = [...$publisher->blockers($product->refresh()), ...($this->isAutomatic ? Automation::violations($product) : [])];
        if ($reasons !== []) {
            $product->update(['problem' => $product->problem ?? mb_substr(implode(' ', $reasons), 0, 490)]);
            $this->log('objava', "$product->sku nije objavljen: ".implode(' ', $reasons), 'warning', $product->supplier_id);

            return;
        }

        // Ručno pauziran proizvod objavljuje samo administrator.
        if ($this->isAutomatic && $product->status !== SupplierProductStatus::Imported) {
            return;
        }

        $publisher->publish($product);
        $this->log('objava', "$product->sku je objavljen.", 'info', $product->supplier_id);
    }

    protected function giveUp(Throwable $e): void
    {
        $product = SupplierProduct::find($this->productId);
        $product?->update(['problem' => mb_substr('Objava nije uspjela: '.$e->getMessage(), 0, 490)]);
        $this->log('objava', "$product?->sku nije objavljen: {$e->getMessage()}", 'error', $product?->supplier_id);
    }
}
