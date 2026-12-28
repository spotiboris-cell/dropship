<?php

namespace App\Models;

use App\Enums\ProductStatus;
use App\Models\Dropshipping\SupplierProductVariant;
use App\Services\Dropshipping\Module;
use App\Support\Text;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Product extends Model
{
    protected $guarded = [];

    /** Nova prodajna cijena koju poslije snimanja treba zapisati u historiju. */
    private ?string $newPrice = null;

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'sale_price' => 'decimal:2',
            'lowest_price' => 'decimal:2',
            'status' => ProductStatus::class,
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Product $product) {
            // Proizvod bez cijene se ne može prodavati.
            if ((float) $product->price <= 0) {
                $product->status = ProductStatus::Hidden;
            }

            if ($product->isDirty(['name', 'brand_id'])) {
                $brand = $product->brand_id ? Brand::whereKey($product->brand_id)->value('name') : '';
                $product->search_text = mb_substr(implode(' ', Text::words("$product->name $brand")), 0, 500);
            }

            $product->comparePrice();
        });

        static::saved(function (Product $product) {
            if ($product->newPrice !== null) {
                $product->prices()->create(['price' => $product->newPrice]);
                $product->newPrice = null;
            }
        });
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class)->withPivot('is_primary');
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('position');
    }

    public function mainImage(): HasOne
    {
        return $this->hasOne(ProductImage::class)->ofMany('position', 'min');
    }

    public function codes(): HasMany
    {
        return $this->hasMany(ProductCode::class);
    }

    public function specs(): HasMany
    {
        return $this->hasMany(ProductAttribute::class);
    }

    public function labels(): BelongsToMany
    {
        return $this->belongsToMany(Label::class);
    }

    /** Prazno kod proizvoda koje trgovina drži sama. */
    public function supplierVariant(): HasOne
    {
        return $this->hasOne(SupplierProductVariant::class);
    }

    public function source(): HasOne
    {
        return $this->hasOne(ProductSource::class);
    }

    public function prices(): HasMany
    {
        return $this->hasMany(ProductPrice::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('status', ProductStatus::Active)->where('price', '>', 0);
    }

    /** Za liste i pretragu: od proizvoda s varijantama vidi se samo glavni. */
    public function scopeListed(Builder $query): void
    {
        $query->active();

        // Dok administrator ne završi nadogradnju baze, kolone još nema, a trgovina mora raditi.
        if (Module::isReady()) {
            $query->whereNull('variant_of_id');
        }
    }

    /** @return Collection<int, Product> sve aktivne varijante istog proizvoda, zajedno s ovom */
    public function siblings(): Collection
    {
        if (! Module::isReady() || $this->variant_label === null) {
            return new Collection;
        }

        $main = $this->variant_of_id ?? $this->id;
        $all = self::active()->where(fn ($q) => $q->whereKey($main)->orWhere('variant_of_id', $main))->orderBy('id')->get();

        return $all->count() > 1 ? $all : new Collection;
    }

    public function scopeOnSale(Builder $query): void
    {
        $query->whereNotNull('sale_price')->where('sale_price', '>', 0)->whereColumn('sale_price', '<', 'price');
    }

    public function isOnSale(): bool
    {
        return $this->sale_price !== null && (float) $this->sale_price > 0 && (float) $this->sale_price < (float) $this->price;
    }

    /** Proizvodi kojima se u trgovini smije prikazati sniženje, vidi isDiscounted(). */
    public function scopeDiscounted(Builder $query): void
    {
        $query->onSale()->when(self::needsLowestPrice(), fn (Builder $query) => $query->whereColumn('lowest_price', '>', 'sale_price'));
    }

    /**
     * Sniženje je samo cijena niža od najniže u 30 dana prije toga (Zakon o zaštiti potrošača, član 19).
     * Akcijska cijena se naplaćuje i bez toga, ali se ne prikazuje kao sniženje.
     */
    public function isDiscounted(): bool
    {
        return $this->isOnSale() && (! self::needsLowestPrice() || (float) $this->lowest_price > (float) $this->sale_price);
    }

    private static function needsLowestPrice(): bool
    {
        return config('shop.country') !== 'BA';
    }

    /** Kad se prodajna cijena mijenja, upisuje najnižu iz prethodnih 30 dana. Cijena skrivenog proizvoda se ne broji. */
    private function comparePrice(): void
    {
        $this->newPrice = null;

        if ($this->status !== ProductStatus::Active || ! $this->isDirty(['price', 'sale_price', 'status'])) {
            return;
        }

        $last = $this->exists ? $this->prices()->latest('id')->first() : null;
        if ($last && (float) $last->price === (float) $this->currentPrice()) {
            return;
        }

        $from = now()->subDays(30);
        // Zadnji zapis prije tog razdoblja važio je i na njegovom početku.
        $older = $last ? $this->prices()->where('created_at', '<=', $from)->latest('id')->value('price') : null;
        $prices = $last ? $this->prices()->where('created_at', '>', $from)->pluck('price') : collect();

        $this->lowest_price = $prices->push($older)->filter()->min();
        $this->newPrice = $this->currentPrice();
    }

    public function currentPrice(): string
    {
        return $this->isOnSale() ? $this->sale_price : $this->price;
    }

    public function isAvailable(): bool
    {
        return $this->status === ProductStatus::Active && $this->stock > 0 && (float) $this->price > 0;
    }

    public function imageUrl(): ?string
    {
        return $this->mainImage?->url();
    }

    public function url(): string
    {
        return route('product', $this->slug);
    }

    public function primaryCategory(): ?Category
    {
        return $this->categories->firstWhere('pivot.is_primary', true) ?? $this->categories->first();
    }

    /** Prva slobodna šifra oblika ART-00001; početak je u config/shop.php. */
    public static function nextSku(): string
    {
        $prefix = config('shop.sku_prefix');
        $last = self::where('sku', 'like', "$prefix-%")->pluck('sku')->map(fn (string $sku) => preg_match('/^'.preg_quote($prefix, '/').'-(\d{1,9})$/', $sku, $m) ? (int) $m[1] : 0)->max() ?? 0;

        return sprintf('%s-%05d', $prefix, $last + 1);
    }

    /** Adresa proizvoda napravljena od naziva, koju još niko ne koristi. */
    public static function freeSlug(string $name): string
    {
        $base = Str::limit(Str::slug($name) ?: 'artikl', 230, '');
        for ($slug = $base, $i = 2; self::where('slug', $slug)->exists(); $i++) {
            $slug = "$base-$i";
        }

        return $slug;
    }

    /** Ručna promjena zalihe, uz zapis ko je i kada mijenjao. */
    public function setStock(int $stock, ?int $userId = null): void
    {
        DB::transaction(function () use ($stock, $userId) {
            $current = self::whereKey($this->id)->lockForUpdate()->firstOrFail();

            if ($current->stock === $stock) {
                return;
            }

            $current->stockMovements()->create([
                'user_id' => $userId,
                'change' => $stock - $current->stock,
                'stock_after' => $stock,
                'reason' => 'ručna promjena',
            ]);
            $current->update(['stock' => $stock]);
        });
        $this->refresh();
    }
}
