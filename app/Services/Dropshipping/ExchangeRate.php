<?php

namespace App\Services\Dropshipping;

use App\Models\Dropshipping\SupplierProduct;
use App\Models\Dropshipping\SupplierSyncLog;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/** Dobavljač računa u USD, a trgovina prodaje u eurima. */
class ExchangeRate
{
    /** Koliko eura vrijedi jedan dolar, bez dodatka za promjenu kursa. */
    public static function rate(): ?float
    {
        $rate = (float) Settings::get('usd_rate');

        return $rate > 0 ? $rate : null;
    }

    public static function toShop(float $usd): float
    {
        return $usd * (self::rate() ?? throw new RuntimeException('Tečaj USD nije upisan u postavkama agenta.')) * (1 + (float) Settings::get('currency_buffer') / 100);
    }

    /** Iznos za filter pretrage kod dobavljača. */
    public static function toUsd(float $amount): float
    {
        return round($amount / (self::rate() ?? throw new RuntimeException('Tečaj USD nije upisan u postavkama agenta.')), 2);
    }

    /** Preuzima tečaj Europske centralne banke. Kad ne uspije, ostaje stari. */
    public static function refresh(): bool
    {
        try {
            $body = Http::connectTimeout(8)->timeout(15)->get(config('dropshipping.exchange_url'))->throw()->body();
            preg_match('/currency=[\'"]USD[\'"]\s+rate=[\'"]([\d.]+)[\'"]/', $body, $match);
            $dollars = (float) ($match[1] ?? 0);

            // Tečaj izvan ovih granica liči na grešku u odgovoru, a ne na promjenu tržišta.
            if ($dollars < 0.5 || $dollars > 2.5) {
                throw new RuntimeException('odgovor nema ispravan kurs.');
            }
        } catch (Throwable $e) {
            SupplierSyncLog::write('sistem', 'Tečaj USD nije preuzet: '.$e->getMessage(), 'warning');

            return false;
        }

        self::save(round(1 / $dollars, 5));

        return true;
    }

    public static function save(float $rate): void
    {
        $old = self::rate();
        Settings::save(['usd_rate' => $rate, 'usd_rate_at' => now()->toIso8601String()]);

        if ($old === null || abs($rate / $old - 1) > 0.002) {
            SupplierProduct::query()->update(['needs_reprice' => true]);
        }
    }
}
