<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductSource extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['imported_at' => 'datetime'];
    }
}
