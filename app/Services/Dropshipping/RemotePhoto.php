<?php

namespace App\Services\Dropshipping;

use App\Support\Photo;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/** Preuzima fotografiju dobavljača na server trgovine. Adrese dolaze izvana, pa se unutrašnja mreža nikad ne otvara. */
class RemotePhoto
{
    private const MAX_BYTES = 12_000_000;

    public static function save(string $url, string $name): string
    {
        $host = self::check($url);
        $response = Http::connectTimeout(8)->timeout(25)->withoutRedirecting()
            // Provjerena adresa je i ona na koju se zahtjev šalje.
            ->withOptions(['curl' => [CURLOPT_RESOLVE => $host ? [$host] : [], CURLOPT_MAXFILESIZE => self::MAX_BYTES]])
            ->get($url)->throw();

        if (! $response->ok() || strlen($response->body()) > self::MAX_BYTES) {
            throw new RuntimeException('Fotografija je prevelika ili nije dostupna.');
        }

        [$content, $extension] = Photo::shrink($response->body());
        $path = 'proizvodi/'.Str::slug($name).'-'.Str::lower(Str::random(6)).".$extension";

        return Storage::disk('public')->put($path, $content) ? $path : throw new RuntimeException('Fotografija se ne može spremiti.');
    }

    /** @return string|null zapis „host:443:ip“ za cURL */
    private static function check(string $url): ?string
    {
        $parts = parse_url($url);
        $host = $parts['host'] ?? '';

        if (($parts['scheme'] ?? '') !== 'https' || $host === '' || isset($parts['port']) || isset($parts['user']) || filter_var(trim($host, '[]'), FILTER_VALIDATE_IP)) {
            throw new RuntimeException('Adresa fotografije nije dozvoljena.');
        }

        // Iza proxy servera ime rješava proxy, a u testovima nema mreže.
        if (app()->runningUnitTests() || getenv('HTTPS_PROXY')) {
            return null;
        }

        $ip = gethostbyname($host);
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            throw new RuntimeException('Adresa fotografije nije dozvoljena.');
        }

        return "$host:443:$ip";
    }
}
