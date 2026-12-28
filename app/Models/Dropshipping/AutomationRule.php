<?php

namespace App\Models\Dropshipping;

use Illuminate\Database\Eloquent\Model;

/** Prekidač automatizacije. Dok nije uključen, agent taj posao ne radi sam. */
class AutomationRule extends Model
{
    public const IMPORT = 'uvoz';

    public const AI = 'ai';

    public const PRICING = 'cijene';

    public const PUBLISH = 'objava';

    public const SYNC_PRICES = 'sync_cijena';

    public const SYNC_STOCK = 'sync_zaliha';

    public const ORDERS = 'narudzbe';

    public const TRACKING = 'pracenje';

    /** Ključ => naziv i objašnjenje. */
    public const ALL = [
        self::IMPORT => ['Uvoz novih proizvoda', 'Jednom dnevno uvozi nove proizvode prema spremljenom filteru i dnevnom ograničenju.'],
        self::AI => ['Prevođenje i AI optimizacija', 'Nove proizvode šalje na AI obradu. Prijedlog bez upozorenja prihvaća se sam.'],
        self::PRICING => ['Računanje prodajnih cijena', 'Primjenjuje pravila marže čim se proizvod uveze ili mu se promijeni trošak.'],
        self::PUBLISH => ['Objavljivanje proizvoda', 'Objavljuje proizvode koji imaju prijevod, kategoriju, zalihu i dovoljnu zaradu.'],
        self::SYNC_PRICES => ['Sinkronizacija cijena', 'Preuzima nove nabavne cijene i prema njima mijenja cijene u webshopu.'],
        self::SYNC_STOCK => ['Sinkronizacija zaliha', 'Zaustavlja prodaju čim dobavljač ostane bez robe.'],
        self::ORDERS => ['Obrada narudžbi', 'Plaćene narudžbe šalje dobavljaču bez ručnog odobrenja, ako je dobavljač odobren.'],
        self::TRACKING => ['Praćenje pošiljki', 'Preuzima broj za praćenje i mijenja status narudžbe.'],
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_enabled' => 'boolean', 'last_run_at' => 'datetime'];
    }

    public static function isOn(string $key): bool
    {
        return self::where('key', $key)->where('is_enabled', true)->exists();
    }

    public static function set(string $key, bool $isEnabled): void
    {
        abort_unless(isset(self::ALL[$key]), 404);
        self::updateOrCreate(['key' => $key], ['is_enabled' => $isEnabled]);
        AuditLog::write($isEnabled ? 'automatizacija uključena' : 'automatizacija isključena', self::ALL[$key][0]);
    }
}
