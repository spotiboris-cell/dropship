<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Cijena po kojoj se proizvod prodavao od trenutka upisa do sljedećeg zapisa. */
class ProductPrice extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['price' => 'decimal:2'];
    }
}
