<?php

namespace App\Support;

use Closure;
use Filament\Forms\Components\Textarea;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/** Podaci o proizvođaču, odgovornoj osobi u EU i upozorenjima, isti za obične proizvode i proizvode dobavljača. */
class ProductSafety
{
    public const FIELDS = ['manufacturer' => 'Proizvođač', 'eu_responsible' => 'Odgovorna osoba u EU', 'safety_warnings' => 'Sigurnosna upozorenja'];

    /** Prije klika na „Završi nadogradnju“ stupaca još nema. */
    public static function isReady(): bool
    {
        return Schema::hasColumn('products', 'manufacturer');
    }

    /** @return string[] Nazivi podataka koji nedostaju */
    public static function missing(Model $product): array
    {
        return array_values(array_filter(self::FIELDS, fn (string $label, string $field) => blank($product->$field), ARRAY_FILTER_USE_BOTH));
    }

    /** @return Textarea[] */
    public static function fields(): array
    {
        $contact = fn (): Closure => function (string $attribute, mixed $value, Closure $fail) {
            if (filled($value) && ! preg_match('/\S+@\S+\.\S+|https?:\/\/|www\./i', $value)) {
                $fail('Dodaj i e-mail ili web adresu.');
            }
        };

        return [
            Textarea::make('manufacturer')->label(self::FIELDS['manufacturer'])->rows(3)->maxLength(500)->rules([$contact])
                ->helperText('Naziv, poštanska adresa i e-mail ili web. Prepiši s pakiranja ili traži od dobavljača.'),
            Textarea::make('eu_responsible')->label(self::FIELDS['eu_responsible'])->rows(3)->maxLength(500)->rules([$contact])
                ->helperText('Uvoznik ili zastupnik u EU: naziv, adresa i e-mail ili web. Ako je proizvođač iz EU, ponovi njegove podatke.'),
            Textarea::make('safety_warnings')->label(self::FIELDS['safety_warnings'])->rows(3)->maxLength(3000)->columnSpanFull()
                ->helperText('Na hrvatskom, onako kako ih navodi proizvođač. Ako ih provjereno nema, upiši: Nema posebnih upozorenja.'),
        ];
    }
}
