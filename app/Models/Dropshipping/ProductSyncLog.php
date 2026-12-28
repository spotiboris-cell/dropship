<?php

namespace App\Models\Dropshipping;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Jedna promjena jednog podatka, npr. nabavne cijene. */
class ProductSyncLog extends Model
{
    public const FIELDS = [
        'cost' => 'Nabavna cijena', 'stock' => 'Zaliha', 'price' => 'Prodajna cijena', 'sku' => 'SKU', 'variant' => 'Varijanta',
        'status' => 'Status', 'shipping' => 'Dostava',
    ];

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function supplierProduct(): BelongsTo
    {
        return $this->belongsTo(SupplierProduct::class);
    }
}
