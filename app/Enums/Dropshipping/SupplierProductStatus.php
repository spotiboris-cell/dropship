<?php

namespace App\Enums\Dropshipping;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum SupplierProductStatus: string implements HasColor, HasLabel
{
    case Imported = 'uvezen';
    case Published = 'objavljen';
    case Paused = 'pauziran';
    case Archived = 'arhiviran';

    public function getLabel(): string
    {
        return match ($this) {
            self::Imported => 'Nije objavljen',
            self::Published => 'Objavljen',
            self::Paused => 'Pauziran',
            self::Archived => 'Povučen iz ponude',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Published => 'success',
            self::Paused => 'warning',
            self::Imported, self::Archived => 'gray',
        };
    }
}
