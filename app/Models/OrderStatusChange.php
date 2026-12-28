<?php

namespace App\Models;

use App\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderStatusChange extends Model
{
    protected $table = 'order_status_history';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['from' => OrderStatus::class, 'to' => OrderStatus::class, 'created_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
