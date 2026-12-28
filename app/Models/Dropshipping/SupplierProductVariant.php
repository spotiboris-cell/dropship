<?php

namespace App\Models\Dropshipping;

use App\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierProductVariant extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['inventory' => 'array', 'written' => 'array', 'is_active' => 'boolean'];
    }

    public function supplierProduct(): BelongsTo
    {
        return $this->belongsTo(SupplierProduct::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
