<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductAttribute extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    public function attribute(): BelongsTo
    {
        return $this->belongsTo(Attribute::class);
    }

    public function display(): string
    {
        if ($this->number === null) {
            return (string) $this->text;
        }

        return rtrim(rtrim(number_format((float) $this->number, 3, ',', ''), '0'), ',').' '.$this->unit;
    }
}
