<?php

namespace App\Support;

use Filament\Support\Colors\Color;

/** Nijanse jedne boje za administraciju. Nijansa 600 je tačno ta boja, a ostale su svjetlije i tamnije. */
class Palette
{
    /** Koliko se dodaje bijele (plus) ili crne (minus) boje. */
    private const STEPS = [50 => 0.95, 100 => 0.89, 200 => 0.76, 300 => 0.58, 400 => 0.36, 500 => 0.16, 600 => 0.0, 700 => -0.16, 800 => -0.32, 900 => -0.46, 950 => -0.62];

    /** @return array<int, string> */
    public static function from(string $hex): array
    {
        $rgb = array_map(hexdec(...), str_split(ltrim($hex, '#'), 2));

        return array_map(fn (float $step) => Color::convertToOklch(vsprintf('#%02x%02x%02x', array_map(
            fn (int $part) => (int) round($step >= 0 ? $part + (255 - $part) * $step : $part * (1 + $step)), $rgb,
        ))), self::STEPS);
    }
}
