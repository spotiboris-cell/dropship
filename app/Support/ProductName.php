<?php

namespace App\Support;

use Illuminate\Support\Str;

/** Sređuje nazive oglasa. Original ostaje u tabeli product_sources. */
class ProductName
{
    public static function clean(string $name): string
    {
        $name = preg_replace('/\s+/u', ' ', trim($name));

        $name = preg_replace_callback('/(?<![\p{L}\d\-])\p{L}{2,}(?![\p{L}\d\-])/u', function (array $m) {
            return config('olx.words')[Str::lower($m[0])] ?? $m[0];
        }, $name);

        // „Lampa lampa LED“ i „PU404 PU404“.
        $name = preg_replace('/(?<!\S)(\S{3,}) \1(?!\S)/iu', '$1', $name);

        return Str::ucfirst($name);
    }

    /**
     * Oznake i modeli iz naziva, npr. NP-FW50 ili L17L3P71. Mjere (18V, 4Ah, 65W) se izostavljaju.
     *
     * @return string[]
     */
    public static function codes(string $name): array
    {
        $codes = [];

        foreach (preg_split('/[\s,\/()+]+/u', $name) as $token) {
            $token = trim($token, ".-–:;\"'*");
            $normalized = Text::normalize($token);

            $isCode = strlen($normalized) >= 3
                && preg_match('/[a-z]/', $normalized)
                && preg_match('/\d/', $normalized);
            $isMeasure = preg_match('/^[\d.,x\-]+(v|ah|mah|w|wh|a|mm|cm|m|kom|h|inch|gb|l|p|s|series)$/i', $token)
                || preg_match('/^(\d+[.,]?\d*)(v|mah|ah|w|a)[\-\/]?(\d+[.,]?\d*)(v|mah|ah|wh|w|a)?$/i', $token);

            if ($isCode && ! $isMeasure) {
                $codes[$normalized] = $token;
            }
        }

        return array_values($codes);
    }
}
