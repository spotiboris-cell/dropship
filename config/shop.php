<?php

/** Sve po čemu se jedna trgovina razlikuje od druge, a ne mijenja se u administraciji. Naziv je APP_NAME u .env. */
return [
    // Kartice preko Stripea. Ključevi stoje samo u .env na serveru.
    'stripe' => [
        'secret' => env('STRIPE_SECRET'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
        'url' => 'https://api.stripe.com/v1',
    ],

    // Početak šifre novih proizvoda, npr. ART-00001. Ne mijenjaj ga kad trgovina već ima proizvode.
    'sku_prefix' => env('SKU_PREFIX', 'ART'),

    // Valuta i država trgovine: BAM i BA, ili EUR i HR. Iznosi se ne preračunavaju, mijenja se samo oznaka.
    'currency' => env('SHOP_CURRENCY', 'BAM'),
    'country' => env('SHOP_COUNTRY', 'BA'),

    // Boja dugmadi i grafova u administraciji. Uzmi tamniju boju, jer je tekst na dugmadima bijel.
    'admin_color' => '#1f5a43',

    // Šta novi proizvod dobije kad se ne upiše drugačije.
    'default_stock' => 5,
    'default_warranty_months' => 12,

    // Služe samo za prvo postavljanje, vidi komandu shop:install.
    'admin_email' => env('ADMIN_EMAIL'),
    'admin_password' => env('ADMIN_PASSWORD'),

    // Dok je lozinka upisana, cijela trgovina je zaključana i skrivena od Googlea.
    'test_password' => env('TEST_PASSWORD'),
];
