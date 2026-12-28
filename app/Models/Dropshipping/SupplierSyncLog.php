<?php

namespace App\Models\Dropshipping;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** Dnevnik rada agenta: veza, uvoz, sinkronizacija, narudžbe i AI. */
class SupplierSyncLog extends Model
{
    public const TYPES = [
        'veza' => 'Veza', 'uvoz' => 'Uvoz', 'sinkronizacija' => 'Sinkronizacija', 'cijene' => 'Cijene', 'objava' => 'Objava',
        'narudzba' => 'Narudžbe', 'ai' => 'AI', 'sistem' => 'Sistem',
    ];

    public const LEVELS = ['info' => 'Informacija', 'warning' => 'Upozorenje', 'error' => 'Greška'];

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['context' => 'array', 'created_at' => 'datetime'];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public static function write(string $type, string $message, string $level = 'info', ?int $supplierId = null, array $context = []): void
    {
        self::create(['type' => $type, 'level' => $level, 'message' => Str::limit($message, 490), 'supplier_id' => $supplierId, 'context' => $context ?: null, 'created_at' => now()]);
    }
}
