<?php

namespace App\Models\Dropshipping;

use App\Enums\Dropshipping\SupplierProductStatus;
use App\Models\Category;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Proizvod dobavljača. U webshopu nastaje tek objavom, a izvorni podaci ostaju ovdje. */
class SupplierProduct extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'original_images' => 'array', 'original_data' => 'array', 'keywords' => 'array', 'tags' => 'array',
            'status' => SupplierProductStatus::class, 'is_available' => 'boolean', 'needs_reprice' => 'boolean', 'shipping_is_exact' => 'boolean',
            'synced_at' => 'datetime', 'published_at' => 'datetime', 'shipping_checked_at' => 'datetime', 'subscribed_at' => 'datetime',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function supplierCategory(): BelongsTo
    {
        return $this->belongsTo(SupplierCategory::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(SupplierProductVariant::class)->orderBy('id');
    }

    public function optimizations(): HasMany
    {
        return $this->hasMany(ProductAiOptimization::class);
    }

    public function latestOptimization(): HasOne
    {
        return $this->hasOne(ProductAiOptimization::class)->latestOfMany();
    }

    public function duplicateOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'duplicate_of_id');
    }

    public function syncLogs(): HasMany
    {
        return $this->hasMany(ProductSyncLog::class)->latest('id');
    }

    public function displayName(): string
    {
        return $this->name ?: $this->original_name;
    }

    public function image(): ?string
    {
        return $this->original_images[0] ?? null;
    }

    public function isPublished(): bool
    {
        return $this->status === SupplierProductStatus::Published;
    }

    /** Kategorija izabrana za proizvod, a ako je nema, ona povezana s kategorijom dobavljača. */
    public function shopCategoryId(): ?int
    {
        return $this->category_id ?? $this->supplierCategory?->category_id;
    }
}
