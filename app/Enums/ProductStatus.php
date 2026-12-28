<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum ProductStatus: string implements HasColor, HasLabel
{
    case Active = 'aktivan';
    case Hidden = 'skriven';

    public function getLabel(): string
    {
        return $this === self::Active ? 'Aktivan' : 'Skriven';
    }

    public function getColor(): string
    {
        return $this === self::Active ? 'success' : 'gray';
    }
}
