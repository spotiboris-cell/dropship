<?php

namespace App\Models\Dropshipping;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Narudžba kod dobavljača. Broj supplier_order_id postoji tek kad je dobavljač potvrdi. */
class SupplierOrder extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'is_sandbox' => 'boolean', 'confirmed_at' => 'datetime', 'shipped_at' => 'datetime',
            'delivered_at' => 'datetime', 'checked_at' => 'datetime',
        ];
    }

    public function dropshippingOrder(): BelongsTo
    {
        return $this->belongsTo(DropshippingOrder::class);
    }
}
