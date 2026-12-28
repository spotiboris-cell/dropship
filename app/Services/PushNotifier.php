<?php

namespace App\Services;

use App\Models\PushDevice;
use App\Models\User;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Obavještenja na telefon (Web Push, RFC 8030 i 8292). Šalje se prazna poruka,
 * pa Google, Apple i Mozilla ne dobijaju nijedan podatak o narudžbi.
 */
class PushNotifier
{
    private const KEY_FILE = 'obavijesti-kljuc.json';

    /** Samo poznati servisi, da se preko administracije ne mogu slati zahtjevi na druge adrese. */
    private const SERVICES = ['fcm.googleapis.com', 'push.services.mozilla.com', 'push.apple.com', 'notify.windows.com'];

    public static function accepts(string $endpoint): bool
    {
        $url = parse_url($endpoint);
        $host = mb_strtolower($url['host'] ?? '');

        return strlen($endpoint) <= 2000 && ($url['scheme'] ?? '') === 'https' && ! isset($url['port'], $url['user'])
            && collect(self::SERVICES)->contains(fn (string $service) => $host === $service || str_ends_with($host, ".$service"));
    }

    public function register(User $user, string $endpoint, string $agent): PushDevice
    {
        return PushDevice::updateOrCreate(['endpoint_hash' => hash('sha256', $endpoint)], [
            'user_id' => $user->id,
            'endpoint' => $endpoint,
            'name' => $this->deviceName($agent),
        ]);
    }

    /**
     * Uređaj na kojem su obavještenja isključena servis više ne prihvata, pa se briše.
     *
     * @param  Collection<int, PushDevice>|null  $devices
     * @return int broj uređaja na koje je poslano
     */
    public function send(?Collection $devices = null): int
    {
        $devices ??= PushDevice::all();

        if ($devices->isEmpty()) {
            return 0;
        }

        $key = $this->key();
        $responses = Http::pool(fn (Pool $pool) => $devices->map(fn (PushDevice $device) => $pool->as((string) $device->id)
            ->connectTimeout(4)->timeout(6)->withoutRedirecting()->withHeaders([
                'Authorization' => 'vapid t='.$this->token($device->endpoint, $key['private']).', k='.$key['public'],
                'TTL' => '86400',
                'Urgency' => 'high',
            ])->withBody('', 'application/octet-stream')->post($device->endpoint))->all());

        return $devices->filter(function (PushDevice $device) use ($responses) {
            $response = $responses[(string) $device->id] ?? null;

            if ($response instanceof Response && $response->successful()) {
                return true;
            }

            if ($response instanceof Response && in_array($response->status(), [404, 410], true)) {
                $device->delete();
            } else {
                Log::warning('Obavještenje nije poslano', ['uredjaj' => $device->id, 'razlog' => $response instanceof Response ? $response->status().' '.mb_substr($response->body(), 0, 200) : $response?->getMessage()]);
            }

            return false;
        })->count();
    }

    public function publicKey(): string
    {
        return $this->key()['public'];
    }

    /** @return array{public: string, private: string} */
    private function key(): array
    {
        $disk = Storage::disk('local');
        $key = json_decode((string) $disk->get(self::KEY_FILE), true);

        if (isset($key['public'], $key['private'])) {
            return $key;
        }

        $pair = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        if ($pair === false || ! openssl_pkey_export($pair, $private)) {
            throw new RuntimeException('Server ne može napraviti ključ za obavještenja.');
        }

        $point = openssl_pkey_get_details($pair)['ec'];
        $key = ['public' => self::encode("\x04".self::pad($point['x']).self::pad($point['y'])), 'private' => $private];
        if (! $disk->put(self::KEY_FILE, json_encode($key))) {
            throw new RuntimeException('Ključ za obavještenja se ne može sačuvati.');
        }

        return $key;
    }

    /** Potpisana potvrda (JWT, ES256) da poruku šalje ova trgovina. */
    private function token(string $endpoint, string $private): string
    {
        $url = parse_url($endpoint);
        $content = self::encode(json_encode(['typ' => 'JWT', 'alg' => 'ES256'])).'.'.self::encode(json_encode([
            'aud' => "https://{$url['host']}",
            'exp' => now()->addHours(12)->timestamp,
            'sub' => rtrim((string) config('app.url'), '/'),
        ], JSON_UNESCAPED_SLASHES));

        if (! openssl_sign($content, $signature, $private, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Obavještenje se ne može potpisati.');
        }

        return $content.'.'.self::encode(self::rawSignature($signature));
    }

    /** OpenSSL daje potpis u DER zapisu, a JWT traži dva broja od po 32 bajta. */
    private static function rawSignature(string $der): string
    {
        $first = ord($der[3]);
        $r = substr($der, 4, $first);
        $s = substr($der, 6 + $first, ord($der[5 + $first]));

        return self::pad(ltrim($r, "\0")).self::pad(ltrim($s, "\0"));
    }

    private static function pad(string $bytes): string
    {
        return str_pad($bytes, 32, "\0", STR_PAD_LEFT);
    }

    private static function encode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    private function deviceName(string $agent): string
    {
        $device = match (true) {
            str_contains($agent, 'iPhone') => 'iPhone',
            str_contains($agent, 'iPad') => 'iPad',
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Macintosh') => 'Mac',
            default => 'Uređaj',
        };
        $browser = match (true) {
            str_contains($agent, 'Edg') => 'Edge',
            str_contains($agent, 'SamsungBrowser') => 'Samsung Internet',
            str_contains($agent, 'Firefox') => 'Firefox',
            str_contains($agent, 'Chrome') => 'Chrome',
            str_contains($agent, 'Safari') => 'Safari',
            default => null,
        };

        return $browser ? "$device, $browser" : $device;
    }
}
