<?php

namespace App\Filament\Concerns;

/** Operater vidi narudžbe i proizvode, a ostalo samo administrator. */
trait AdminOnly
{
    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isAdmin();
    }
}
