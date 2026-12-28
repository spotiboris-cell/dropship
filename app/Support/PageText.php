<?php

namespace App\Support;

use App\Models\Page;
use App\Models\Setting;
use App\Services\Payments;

/** Oznake kao {telefon} u tekstovima stranica zamjenjuje podacima iz Postavki trgovine. */
class PageText
{
    /** Tekstovi s kojima trgovina počinje: adresa => naslov, redom kako stoje u podnožju. */
    public const PAGES = [
        'dostava' => 'Dostava',
        'povrat-i-reklamacije' => 'Povrat i reklamacije',
        'obrazac-za-raskid' => 'Obrazac za jednostrani raskid',
        'jamstvo' => 'Jamstvo',
        'kontakt' => 'Kontakt',
        'uvjeti-kupnje' => 'Uvjeti kupnje',
        'privatnost' => 'Privatnost',
        'o-nama' => 'O nama',
    ];

    public static function prepared(string $slug): string
    {
        return trim(file_get_contents(database_path("stranice/$slug.html")));
    }

    public static function html(Page $page): string
    {
        return str(strtr((string) $page->body, self::values()))->sanitizeHtml()->toString();
    }

    /** Opisuje samo načine koji su stvarno uključeni, pa uvjeti kupnje uvijek odgovaraju blagajni. */
    private static function payment(): string
    {
        if (Payments::isCashOnly()) {
            return 'Plaćaš gotovinom kuriru kada preuzmeš paket. Kartice i plaćanje unaprijed ne primamo.';
        }

        $texts = array_intersect_key([
            Payments::CASH => 'Pouzećem plaćaš gotovinom kuriru kada preuzmeš paket.',
            Payments::BANK => 'Kod uplate na račun podatke za uplatu dobivaš odmah nakon narudžbe, a paket šaljemo kad uplata stigne.',
            Payments::CARD => 'Karticom plaćaš na zaštićenoj stranici pružatelja platnih usluga Stripe, odmah nakon narudžbe.',
        ], $methods = Payments::methods());

        return implode(' ', $texts).(isset($methods[Payments::CASH]) ? ' Proizvode koje šalje naš dobavljač ne možeš platiti pouzećem.' : '');
    }

    /** @return array<string, string> */
    private static function values(): array
    {
        $phone = '<a href="'.e(Shop::phoneLink()).'">'.e(Shop::phone()).'</a>';
        $email = '<a href="mailto:'.e(Shop::email()).'">'.e(Shop::email()).'</a>';
        $optional = fn (string $key, string $label) => ($value = trim((string) Setting::get($key))) === '' ? null : e("$label: $value");

        return [
            '{telefon}' => $phone,
            '{email}' => $email,
            '{radno_vrijeme}' => e(mb_strtolower((string) Setting::get('hours'))),
            '{cijena_dostave}' => Text::shortKm(Shop::deliveryFee()),
            '{besplatna_dostava}' => Text::shortKm(Shop::freeDeliveryOver()),
            '{rok_dostave}' => e(Shop::deliveryTime()),
            '{placanje}' => e(self::payment()),
            '{rok_povrata}' => e((string) Setting::get('return_days', '14')),
            '{podaci_firme}' => implode('<br>', array_filter([
                e((string) Setting::get('company')),
                e((string) Setting::get('address')),
                $optional('oib', 'OIB'),
                $optional('pdv', 'PDV ID broj'),
                $optional('registar', 'Upis u registar'),
                "Telefon: $phone",
                "E-mail: $email",
            ])),
        ];
    }
}
