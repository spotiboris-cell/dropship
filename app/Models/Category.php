<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Category extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_visible' => 'boolean'];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('position');
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class)->withPivot('is_primary');
    }

    /** Slika iz administracije, a bez nje zadana slika trgovine iz public/slike-kategorija/{adresa}.webp. */
    public function imageUrl(): ?string
    {
        if ($this->image) {
            return Storage::disk('public')->url($this->image);
        }

        $file = 'slike-kategorija/'.basename((string) $this->slug).'.webp';

        return ! $this->parent_id && is_file(public_path($file)) ? asset($file) : null;
    }

    public function url(): string
    {
        return $this->parent_id
            ? route('category', [$this->parent->slug, $this->slug])
            : route('category', [$this->slug]);
    }
}
