<?php

namespace App\Models\Dropshipping;

use App\Models\Category;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductAiOptimization extends Model
{
    public const WAITING = 'ceka';

    public const READY = 'spremno';

    public const ACCEPTED = 'prihvaceno';

    public const REJECTED = 'odbijeno';

    public const FAILED = 'greska';

    public const LABELS = [
        self::WAITING => 'U obradi', self::READY => 'Čeka pregled', self::ACCEPTED => 'Prihvaćeno', self::REJECTED => 'Odbijeno', self::FAILED => 'Greška',
    ];

    public const COLORS = [
        self::WAITING => 'info', self::READY => 'warning', self::ACCEPTED => 'success', self::REJECTED => 'gray', self::FAILED => 'danger',
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['keywords' => 'array', 'tags' => 'array', 'warnings' => 'array', 'accepted_at' => 'datetime'];
    }

    public function supplierProduct(): BelongsTo
    {
        return $this->belongsTo(SupplierProduct::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }
}
