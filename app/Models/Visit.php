<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Jedna otvorena stranica. Izvor ima samo prva stranica posjetioca u danu. */
class Visit extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];
}
