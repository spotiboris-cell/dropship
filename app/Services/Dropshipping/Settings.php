<?php

namespace App\Services\Dropshipping;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Postavke agenta. Ključevi za servise nisu ovdje, nego u .env ili šifrirani uz dobavljača. */
class Settings
{
    public const DEFAULTS = [
        // Cijene
        'usd_rate' => null,
        'usd_rate_at' => null,
        'usd_rate_auto' => true,
        'currency_buffer' => 2.0,
        'vat_percent' => 25.0,
        'payment_percent' => 1.5,
        'payment_fixed' => 0.25,
        'customs_fee' => 3.0,
        'other_costs' => 0.0,
        'min_profit' => 2.0,
        'min_margin' => 10.0,
        'min_price' => 4.90,
        'rounding' => '0.90',

        // Dostava i skladišta
        'country' => 'HR',
        'only_eu' => false,
        'max_delivery_days' => 20,
        'default_shipping' => null,

        // Pravila za automatski rad
        'max_new_per_day' => 100,
        'cost_from' => null,
        'cost_to' => null,
        'min_rating' => null,
        'auto_import_filters' => [],

        // Sinkronizacija
        'sync_interval' => 60,
        'stock_buffer' => 0,
        'verified_stock_only' => false,
        'when_out_of_stock' => 'nedostupan',
        'overwrite_manual_price' => false,
        'overwrite_manual_content' => false,
        'max_images' => 5,
        'max_variants' => 30,

        // Narudžbe
        'require_payment' => true,
        'pay_from_balance' => false,
        'sandbox' => true,
        'max_cost_increase' => 10.0,
        'notify_customer' => true,
        'prepay_import_tax' => true,

        // AI
        'ai_model' => 'claude-opus-5-6',
        'ai_daily_limit' => 200,
    ];

    /** Svakih 15, 30 i 60 minuta ili jednom dnevno. */
    public const INTERVALS = [15 => 'Svakih 15 minuta', 30 => 'Svakih 30 minuta', 60 => 'Svakih sat vremena', 1440 => 'Jednom dnevno'];

    public const ROUNDING = ['0.90' => 'Na ,90 (19,90)', '0.99' => 'Na ,99 (19,99)', '0.50' => 'Na ,50 i cijele (19,50)', '1.00' => 'Na cijele (20,00)', '0.01' => 'Bez zaokruživanja'];

    /** Modeli koje administrator može izabrati za AI obradu. */
    public const AI_MODELS = [
        'claude-opus-5-6' => 'Claude Opus 5.6, najbolji tekstovi',
        'claude-sonnet-5-6' => 'Claude Sonnet 5.6, upola jeftiniji',
        'claude-haiku-5-5' => 'Claude Haiku 5.5, najjeftiniji',
    ];

    private const CACHE = 'dropshipping-postavke';

    public static function get(string $key): mixed
    {
        if (! array_key_exists($key, self::DEFAULTS)) {
            throw new InvalidArgumentException("Nepoznata postavka: $key");
        }

        $all = self::all();

        return $all[$key];
    }

    /** @return array<string, mixed> */
    public static function all(): array
    {
        $saved = Cache::rememberForever(self::CACHE, fn () => DB::table('dropshipping_settings')->pluck('value', 'key')->map(fn ($value) => json_decode((string) $value, true))->all());

        return array_intersect_key($saved, self::DEFAULTS) + self::DEFAULTS;
    }

    /** @param array<string, mixed> $values */
    public static function save(array $values): void
    {
        foreach (array_intersect_key($values, self::DEFAULTS) as $key => $value) {
            DB::table('dropshipping_settings')->updateOrInsert(['key' => $key], ['value' => json_encode($value)]);
        }

        Cache::forget(self::CACHE);
    }
}
