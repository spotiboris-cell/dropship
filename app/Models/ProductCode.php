<?php

namespace App\Models;

use App\Support\Text;
use Illuminate\Database\Eloquent\Model;

class ProductCode extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::saving(fn (ProductCode $code) => $code->normalized = Text::normalize($code->code));
    }
}
