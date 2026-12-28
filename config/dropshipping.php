<?php

use App\Services\Dropshipping\Suppliers\CjAdapter;

/** Tehničke postavke agenta. Pravila cijena, automatizacije i granice mijenjaju se u administraciji. */
return [
    // Ključ dobavljača iz tablice suppliers => klasa koja s njim razgovara.
    'suppliers' => [
        'cj' => CjAdapter::class,
    ],

    'cj' => [
        'url' => 'https://developers.cjdropshipping.com/api2.0/v1',

        // Ključ iz .env ima prednost nad onim upisanim u administraciji.
        'key' => env('CJ_API_KEY'),

        // Besplatni nivo: 1 zahtjev u sekundi i 50.000 bodova dnevno. Plus ima 2, Prime 4, Advanced 6 u sekundi.
        'per_second' => (float) env('CJ_PER_SECOND', 1),
        'points_per_day' => (int) env('CJ_POINTS_PER_DAY', 50000),

        // Bodovi koje uvoz i sinkronizacija ne diraju, da narudžbe uvijek mogu proći.
        'points_reserved' => 2000,
    ],

    'ai' => [
        'key' => env('ANTHROPIC_API_KEY'),
        'url' => 'https://api.anthropic.com/v1/messages',
    ],

    // Države EU, za izbor „samo EU skladišta“ i za carinu.
    'eu' => ['AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'ES', 'FI', 'FR', 'GR', 'HR', 'HU', 'IE', 'IT', 'LT', 'LU', 'LV', 'MT', 'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK'],

    // Zadnji uspješan pokušaj i koliko dugo se čuvaju dnevnici i kopije podataka, u danima.
    'keep_logs' => 90,
    'keep_backups' => 7,

    'exchange_url' => 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml',
];
