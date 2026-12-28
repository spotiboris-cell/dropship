<?php

namespace App\Models;

use App\Enums\OlxAdStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OlxAd extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['status' => OlxAdStatus::class, 'price' => 'decimal:2', 'old_price' => 'decimal:2'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function brandProposal(): BelongsTo
    {
        return $this->belongsTo(OlxProposal::class, 'brand_proposal_id');
    }

    public function categoryProposal(): BelongsTo
    {
        return $this->belongsTo(OlxProposal::class, 'category_proposal_id');
    }

    public function canBeAdded(): bool
    {
        return $this->product_id === null && str_starts_with($this->url, '/artikal/');
    }

    /** Oglasi za uvoz svih odjednom. Oni koji možda već postoje u webshopu traže da ih neko pogleda. */
    public function scopeImportable(Builder $query): void
    {
        $query->whereIn('status', [OlxAdStatus::New, OlxAdStatus::Existing])->whereNull('product_id')->where('url', 'like', '/artikal/%')
            ->where(fn (Builder $query) => $query->whereNull('note')->orWhere('note', 'not like', 'Možda isti%'));
    }

    public function link(): string
    {
        return "https://olx.ba$this->url";
    }
}
