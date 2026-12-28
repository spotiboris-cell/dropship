<?php

namespace App\Models;

use App\Support\Text;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    protected $guarded = [];

    /** Ključ => naziv u administraciji i početna vrijednost. */
    private const DEFAULTS = [
        'delivery_fee' => ['Cijena dostave (€)', '6'],
        'free_delivery_over' => ['Besplatna dostava preko (€)', '75'],
        'delivery_time' => ['Rok dostave', 'najviše 30 dana'],
        'return_days' => ['Rok za povrat (dana)', '14'],
        'phone' => ['Telefon', null],
        'hours' => ['Radno vrijeme', null],
        'company' => ['Tvrtka', null],
        'address' => ['Adresa', null],
        'oib' => ['OIB', null],
        'pdv' => ['PDV ID broj (ako je tvrtka u sustavu PDV-a)', null],
        'registar' => ['Upis u registar (sud, MBS, temeljni kapital, uprava)', null],
        'email' => ['E-mail koji vide kupci', null],
        'order_email' => ['E-mail na koji stižu narudžbe', null],
        'cash_on_delivery' => ['Plaćanje pouzećem (da ili ne)', 'da'],
        'bank_recipient' => ['Uplata na račun: primatelj', null],
        'bank_iban' => ['Uplata na račun: IBAN', null],
        'bank_name' => ['Uplata na račun: banka i SWIFT', null],
        'olx_shop' => ['OLX trgovina (adresa)', null],
    ];

    /** Postavke koje smiju ostati prazne. */
    public const OPTIONAL = ['pdv', 'registar', 'olx_shop', 'cash_on_delivery', 'bank_recipient', 'bank_iban', 'bank_name'];

    /** Dodaje postavke kojih nema. Postojeće vrijednosti ne mijenja. */
    public static function addMissing(): void
    {
        foreach (self::DEFAULTS as $key => [$label, $value]) {
            // OLX radi samo u BiH.
            if ($key === 'olx_shop' && config('shop.country') !== 'BA') {
                continue;
            }

            self::firstOrCreate(['key' => $key], ['label' => str_replace('€', Text::currency(), $label), 'value' => $value]);
        }
    }

    /** @return string[] nazivi obaveznih postavki koje još nisu upisane */
    public static function missing(): array
    {
        return self::query()->whereNotIn('key', self::OPTIONAL)->get()->filter(fn (self $setting) => blank($setting->value))->pluck('label')->all();
    }

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget('settings'));
        static::deleted(fn () => Cache::forget('settings'));
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        $all = Cache::rememberForever('settings', fn () => self::query()->pluck('value', 'key')->all());

        return $all[$key] ?? $default;
    }
}
