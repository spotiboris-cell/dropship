<?php

namespace App\Models\Dropshipping;

use App\Enums\Dropshipping\DropshippingOrderStatus;
use App\Models\Order;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Dio narudžbe kupca koji jedan dobavljač šalje iz jedne države. */
class DropshippingOrder extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'status' => DropshippingOrderStatus::class, 'lines' => 'array',
            'approved_at' => 'datetime', 'retry_at' => 'datetime', 'locked_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function supplierOrder(): HasOne
    {
        return $this->hasOne(SupplierOrder::class);
    }
}
