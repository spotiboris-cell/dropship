<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum OlxAdStatus: string implements HasColor, HasLabel
{
    case New = 'novi';
    case Added = 'dodan';
    case Linked = 'povezan';
    case Existing = 'zatecen';
    case Ignored = 'zanemaren';

    public function getLabel(): string
    {
        return match ($this) {
            self::New => 'Čeka dodavanje',
            self::Added => 'Dodan s OLX-a',
            self::Linked => 'Već u webshopu',
            self::Existing => 'Nije u webshopu',
            self::Ignored => 'Zanemaren',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::New => 'warning',
            self::Added => 'success',
            self::Linked => 'info',
            self::Existing, self::Ignored => 'gray',
        };
    }
}
