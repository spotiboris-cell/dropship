<?php

namespace App\Filament\Resources\Redirects;

use App\Filament\Concerns\AdminOnly;
use App\Filament\Resources\Redirects\Pages\ManageRedirects;
use App\Models\Redirect;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class RedirectResource extends Resource
{
    use AdminOnly;

    protected static ?string $model = Redirect::class;

    protected static ?string $modelLabel = 'preusmjerenje';

    protected static ?string $pluralModelLabel = 'Preusmjerenja';

    protected static string|UnitEnum|null $navigationGroup = 'Podešavanja';

    protected static ?int $navigationSort = 2;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowRightCircle;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('from')->label('Stara adresa')->required()->unique()->startsWith('/')->maxLength(190),
            TextInput::make('to')->label('Nova adresa')->required()->regex('~^/(?!/)~')->different('from')->maxLength(190),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('from')->label('Stara adresa')->searchable(),
                TextColumn::make('to')->label('Nova adresa')->searchable(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageRedirects::route('/')];
    }
}
