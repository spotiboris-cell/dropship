<?php

namespace App\Support;

use App\Models\Setting;

/** Pravila prodaje koja se mijenjaju u administraciji. */
class Shop
{
    public static function deliveryFee(): float
    {
        return (float) Setting::get('delivery_fee', '6');
    }

    public static function freeDeliveryOver(): float
    {
        return (float) Setting::get('free_delivery_over', '75');
    }

    public static function deliveryFor(float $subtotal): float
    {
        return $subtotal > self::freeDeliveryOver() ? 0.0 : self::deliveryFee();
    }

    public static function deliveryTime(): string
    {
        return (string) Setting::get('delivery_time', 'najviše 30 dana');
    }

    public static function phone(): string
    {
        return (string) Setting::get('phone');
    }

    public static function email(): string
    {
        return (string) Setting::get('email');
    }

    public static function name(): string
    {
        return (string) config('app.name');
    }

    /** @return string[] adrese za obavijesti o narudžbama, u postavci odvojene zarezom */
    public static function orderEmails(?string $value = null): array
    {
        return array_values(array_unique(preg_split('/[\s,;]+/', (string) ($value ?? Setting::get('order_email')), -1, PREG_SPLIT_NO_EMPTY)));
    }

    /** Adresa liste aktivnih oglasa. Prihvata i adresu prepisanu iz preglednika. */
    public static function olxAddress(?string $value = null): ?string
    {
        $isShop = preg_match('#^(?:https://)?(?:www\.)?olx\.ba/shops/([\w.\-]+)(?:[/?].*)?$#i', trim((string) ($value ?? Setting::get('olx_shop'))), $m);

        return $isShop ? "https://olx.ba/shops/$m[1]/aktivni" : null;
    }

    public static function dialCode(): string
    {
        return config('shop.country') === 'BA' ? '387' : '385';
    }

    /** Država u rečenici „dostava u cijeloj …“. */
    public static function countryName(): string
    {
        return config('shop.country') === 'BA' ? 'BiH' : 'Hrvatskoj';
    }

    public static function phoneLink(): string
    {
        return 'tel:+'.self::dialCode().ltrim(preg_replace('/\D/', '', self::phone()), '0');
    }
}
