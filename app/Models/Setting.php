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
        'delivery_fee' => ['Cijena dostave (KM)', '12'],
        'free_delivery_over' => ['Besplatna dostava preko (KM)', '150'],
        'delivery_time' => ['Rok dostave', '24 do 48 sati'],
        'return_days' => ['Rok za povrat (dana)', '15'],
        'phone' => ['Telefon', null],
        'hours' => ['Radno vrijeme', null],
        'company' => ['Firma', null],
        'address' => ['Adresa', null],
        'jib' => ['JIB', null],
        'pdv' => ['PDV broj (ako je firma u sistemu PDV-a)', null],
        'mb' => ['Matični broj', null],
        'email' => ['E-mail koji vide kupci', null],
        'order_email' => ['E-mail na koji stižu narudžbe', null],
        'cash_on_delivery' => ['Plaćanje pouzećem (da ili ne)', 'da'],
        'bank_recipient' => ['Uplata na račun: primalac', null],
        'bank_iban' => ['Uplata na račun: IBAN', null],
        'bank_name' => ['Uplata na račun: banka i SWIFT', null],
        'olx_shop' => ['OLX trgovina (adresa)', null],
    ];

    /** Postavke koje smiju ostati prazne. */
    public const OPTIONAL = ['jib', 'pdv', 'mb', 'olx_shop', 'cash_on_delivery', 'bank_recipient', 'bank_iban', 'bank_name'];

    /** Dodaje postavke kojih nema. Postojeće vrijednosti ne mijenja. */
    public static function addMissing(): void
    {
        foreach (self::DEFAULTS as $key => [$label, $value]) {
            self::firstOrCreate(['key' => $key], ['label' => str_replace('KM', Text::currency(), $label), 'value' => $value]);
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
