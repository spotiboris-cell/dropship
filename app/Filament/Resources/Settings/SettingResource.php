<?php

namespace App\Filament\Resources\Settings;

use App\Filament\Concerns\AdminOnly;
use App\Filament\Resources\Settings\Pages\ManageSettings;
use App\Models\Setting;
use App\Support\Shop;
use BackedEnum;
use Closure;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class SettingResource extends Resource
{
    use AdminOnly;

    protected static ?string $model = Setting::class;

    protected static ?string $modelLabel = 'postavka';

    protected static ?string $pluralModelLabel = 'Postavke trgovine';

    protected static ?string $navigationLabel = 'Postavke trgovine';

    protected static string|UnitEnum|null $navigationGroup = 'Postavke';

    protected static ?int $navigationSort = 1;

    protected static string|BackedEnum|null $navigationIcon = 'lucide-settings';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('value')->label(fn (Setting $record) => $record->label)->required(fn (Setting $record) => ! in_array($record->key, Setting::OPTIONAL))->maxLength(fn (Setting $record) => $record->key === 'order_email' ? 1000 : 190)->columnSpanFull()
                ->helperText(fn (Setting $record) => match ($record->key) {
                    'order_email' => 'Za više primatelja odvoji adrese zarezom, najviše 10.',
                    'pdv' => 'HR i 11 znamenki, npr. HR12345678901.',
                    'registar' => 'Npr. Trgovački sud u Zagrebu, MBS 080000000, temeljni kapital 2.500,00 € uplaćen u cijelosti, direktor Ime Prezime.',
                    'olx_shop' => 'Npr. https://olx.ba/shops/naziv. Kad je upisana, u izborniku se pojavi OLX oglasi.',
                    'cash_on_delivery' => 'Proizvodi dobavljača se nikad ne plaćaju pouzećem, bez obzira na ovu postavku.',
                    'bank_iban' => 'Kad upišeš IBAN i primatelja, kupci mogu platiti uplatom na račun.',
                    default => null,
                })
                ->rules(fn (Setting $record) => match ($record->key) {
                    'delivery_fee', 'free_delivery_over' => ['numeric', 'min:0', 'max:10000'],
                    'return_days' => ['integer', 'min:14', 'max:365'],
                    'oib' => ['digits:11'],
                    'pdv' => ['regex:/^HR\d{11}$/'],
                    'order_email' => [function (string $attribute, mixed $value, Closure $fail) {
                        $emails = Shop::orderEmails((string) $value);
                        $wrong = array_filter($emails, fn (string $email) => ! filter_var($email, FILTER_VALIDATE_EMAIL));

                        if ($wrong !== []) {
                            $fail('Ova adresa nije ispravna: '.implode(', ', $wrong));
                        } elseif (count($emails) < 1 || count($emails) > 10) {
                            $fail('Upiši od 1 do 10 adresa.');
                        }
                    }],
                    'cash_on_delivery' => ['in:da,ne'],
                    'bank_iban' => ['regex:/^[A-Z]{2}\d{2}[A-Z0-9 ]{10,40}$/'],
                    'email' => ['email'],
                    'olx_shop' => [function (string $attribute, mixed $value, Closure $fail) {
                        if (Shop::olxAddress((string) $value) === null) {
                            $fail('Adresa treba izgledati ovako: https://olx.ba/shops/naziv');
                        }
                    }],
                    default => [],
                }),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('label')->label('Postavka'),
                TextColumn::make('value')->label('Vrijednost')->placeholder('Nije upisano')->wrap(),
            ])
            ->paginated(false)
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageSettings::route('/')];
    }
}
