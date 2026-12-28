<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum OrderStatus: string implements HasColor, HasLabel
{
    case New = 'nova';
    case Confirmed = 'potvrdjena';
    case Processing = 'u_obradi';
    case Shipped = 'poslana';
    case Delivered = 'isporucena';
    case Cancelled = 'otkazana';
    case Returned = 'vracena';

    public function getLabel(): string
    {
        return match ($this) {
            self::New => 'Nova',
            self::Confirmed => 'Potvrđena',
            self::Processing => 'U obradi',
            self::Shipped => 'Poslana',
            self::Delivered => 'Isporučena',
            self::Cancelled => 'Otkazana',
            self::Returned => 'Vraćena',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::New => 'warning',
            self::Confirmed, self::Processing, self::Shipped => 'info',
            self::Delivered => 'success',
            self::Cancelled, self::Returned => 'danger',
        };
    }

    /** Poslane i isporučene narudžbe trebaju za knjigovodstvo i reklamacije. */
    public function canBeDeleted(): bool
    {
        return ! in_array($this, [self::Shipped, self::Delivered], true);
    }

    /** Roba iz otkazane ili vraćene narudžbe vraća se na zalihu. */
    public function releasesStock(): bool
    {
        return in_array($this, [self::Cancelled, self::Returned], true);
    }
}
