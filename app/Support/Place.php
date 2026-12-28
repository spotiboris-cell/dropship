<?php

namespace App\Support;

/**
 * Država i približan grad iz IP adrese, iz fajlova na našem serveru (database/lokacije, izvor DB-IP).
 * Zapisi su poredani po početku opsega: ipv4.bin ima 4 bajta početka i 2 bajta oznake, a ipv6.bin 8 i 2.
 * Oznaka je redni broj u nazivi.json. Grad postoji samo za Bosnu i Hercegovinu.
 */
class Place
{
    public const UNKNOWN = 'Nepoznato';

    /** @return array{country: string, city: ?string} */
    public static function find(?string $ip): array
    {
        $bytes = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) ? inet_pton($ip) : false;
        $label = $bytes === false ? null : self::label(strlen($bytes) === 4 ? 'ipv4.bin' : 'ipv6.bin', strlen($bytes) === 4 ? $bytes : substr($bytes, 0, 8));
        [$country, $city] = $label === null ? [self::UNKNOWN, ''] : json_decode(file_get_contents(self::path('nazivi.json')), true)[$label];

        return ['country' => $country, 'city' => $city === '' ? null : $city];
    }

    private static function label(string $name, string $start): ?int
    {
        $size = strlen($start) + 2;
        $file = fopen(self::path($name), 'rb');
        $low = 0;
        $high = intdiv(fstat($file)['size'], $size) - 1;
        $label = null;

        while ($low <= $high) {
            $middle = intdiv($low + $high, 2);
            fseek($file, $middle * $size);
            $record = fread($file, $size);

            if (strcmp(substr($record, 0, -2), $start) <= 0) {
                $label = unpack('n', substr($record, -2))[1];
                $low = $middle + 1;
            } else {
                $high = $middle - 1;
            }
        }
        fclose($file);

        return $label;
    }

    private static function path(string $name): string
    {
        return database_path("lokacije/$name");
    }
}
