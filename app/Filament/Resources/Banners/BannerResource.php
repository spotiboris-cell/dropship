<?php

namespace App\Filament\Resources\Banners;

use App\Filament\Concerns\AdminOnly;
use App\Filament\Resources\Banners\Pages\ManageBanners;
use App\Models\Banner;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use UnitEnum;

class BannerResource extends Resource
{
    use AdminOnly;

    protected static ?string $model = Banner::class;

    protected static ?string $modelLabel = 'baner';

    protected static ?string $pluralModelLabel = 'Baneri';

    protected static string|UnitEnum|null $navigationGroup = 'Sadržaj';

    protected static ?int $navigationSort = 2;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPhoto;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->label('Naslov')->required()->maxLength(120),
            TextInput::make('text')->label('Tekst')->maxLength(190),
            TextInput::make('link')->label('Link')->placeholder('/akcije')->regex('~^(/(?!/)|https://)~')->validationMessages(['regex' => 'Link počinje sa / ili https://'])->maxLength(190),
            FileUpload::make('image')->label('Slika')->image()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->disk('public')->directory('baneri')->maxSize(4096),
            DateTimePicker::make('starts_at')->label('Prikazuj od'),
            DateTimePicker::make('ends_at')->label('Prikazuj do')->after('starts_at'),
            Toggle::make('is_active')->label('Aktivan'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')->label('Naslov'),
                ToggleColumn::make('is_active')->label('Aktivan'),
                TextColumn::make('ends_at')->label('Do')->dateTime('d. m. Y. H:i'),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageBanners::route('/')];
    }
}
