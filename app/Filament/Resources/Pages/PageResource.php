<?php

namespace App\Filament\Resources\Pages;

use App\Filament\Concerns\AdminOnly;
use App\Filament\Resources\Pages\Pages\ManagePages;
use App\Models\Page;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class PageResource extends Resource
{
    use AdminOnly;

    protected static ?string $model = Page::class;

    protected static ?string $modelLabel = 'stranica';

    protected static ?string $pluralModelLabel = 'Stranice';

    protected static string|UnitEnum|null $navigationGroup = 'Sadržaj';

    protected static ?int $navigationSort = 1;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->label('Naslov')->required()->maxLength(190),
            TextInput::make('slug')->label('Adresa (slug)')->required()->alphaDash()->unique()->maxLength(190),
            RichEditor::make('body')->label('Tekst')->toolbarButtons([['bold', 'italic', 'link'], ['h2', 'h3', 'bulletList', 'orderedList'], ['undo', 'redo']])->columnSpanFull()
                ->requiredIfAccepted('is_published')
                ->helperText('Oznake se same zamjenjuju podacima iz Postavki trgovine: {podaci_firme}, {telefon}, {email}, {radno_vrijeme}, {cijena_dostave}, {besplatna_dostava}, {rok_povrata}'),
            TextInput::make('position')->label('Redoslijed')->integer()->minValue(0)->default(0)->required(),
            Toggle::make('is_published')->label('Objavljena'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')->label('Naslov')->searchable(),
                IconColumn::make('is_published')->label('Objavljena')->boolean(),
                TextColumn::make('updated_at')->label('Izmijenjena')->dateTime('d. m. Y. H:i'),
            ])
            ->defaultSort('position')
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManagePages::route('/')];
    }
}
