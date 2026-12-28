<?php

namespace App\Support;

use Illuminate\Support\Str;

class Text
{
    /** „NP-FW50“, „NP FW50“ i „npfw50“ postaju „npfw50“. */
    public static function normalize(?string $value): string
    {
        return preg_replace('/[^a-z0-9]/', '', Str::lower(Str::ascii((string) $value)));
    }

    /** @return string[] normalizovane riječi */
    public static function words(?string $value): array
    {
        $words = array_map(self::normalize(...), preg_split('/\s+/u', trim((string) $value)) ?: []);

        return array_values(array_filter($words, fn (string $word) => $word !== ''));
    }

    /** Oznaka valute trgovine: KM ili €. */
    public static function currency(): string
    {
        return config('shop.currency') === 'EUR' ? '€' : 'KM';
    }

    /** Iznos u rečenici: 12 KM, ali 12,50 KM. */
    public static function shortKm(float|string $amount): string
    {
        return str_replace(',00', '', self::km($amount));
    }

    /** Iznos u valuti trgovine, npr. 12,50 KM ili 12,50 €. */
    public static function km(float|string $amount): string
    {
        return number_format((float) $amount, 2, ',', '.').' '.self::currency();
    }
}
