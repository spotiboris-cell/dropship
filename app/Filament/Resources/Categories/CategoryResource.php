<?php

namespace App\Filament\Resources\Categories;

use App\Filament\Concerns\AdminOnly;
use App\Filament\Resources\Categories\Pages\ManageCategories;
use App\Models\Category;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\TextInputColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use UnitEnum;

class CategoryResource extends Resource
{
    use AdminOnly;

    protected static ?string $model = Category::class;

    protected static ?string $modelLabel = 'kategorija';

    protected static ?string $pluralModelLabel = 'Kategorije';

    protected static string|UnitEnum|null $navigationGroup = 'Katalog';

    protected static ?int $navigationSort = 2;

    protected static string|BackedEnum|null $navigationIcon = 'lucide-layout-grid';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Naziv')->required()->maxLength(190),
            TextInput::make('slug')->label('Adresa (slug)')->required()->alphaDash()->maxLength(190),
            Select::make('parent_id')->label('Glavna kategorija')
                ->relationship('parent', 'name', fn ($query, $record) => $query->whereNull('parent_id')->when($record, fn ($q) => $q->whereKeyNot($record->id)))
                ->disabled(fn ($record) => (bool) $record?->children()->exists()),
            TextInput::make('position')->label('Redoslijed')->integer()->minValue(0)->default(0)->required(),
            FileUpload::make('image')->label('Slika')->image()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->disk('public')->directory('kategorije')->maxSize(4096)
                ->helperText('Najbolje vodoravna fotografija, barem 1200 x 900 točaka. Bez nje se prikazuje zadana slika trgovine, ako postoji.')->columnSpanFull(),
            Textarea::make('intro')->label('Kratak uvod')->columnSpanFull(),
            TextInput::make('seo_title')->label('Naslov za Google')->maxLength(190),
            TextInput::make('seo_description')->label('Opis za Google')->maxLength(190),
            Toggle::make('is_visible')->label('Vidljiva u trgovini')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('slika')->label('Slika')->state(fn (Category $record) => $record->imageUrl())->imageWidth(64)->imageHeight(48)->extraImgAttributes(['class' => 'rounded-lg', 'style' => 'object-fit: cover']),
                TextColumn::make('name')->label('Naziv')->searchable()->sortable(),
                TextColumn::make('parent.name')->label('Glavna kategorija')->sortable(),
                TextColumn::make('products_count')->label('Proizvoda')->counts('products')->sortable(),
                TextInputColumn::make('position')->label('Redoslijed')->rules(['required', 'integer', 'min:0'])->sortable(),
                ToggleColumn::make('is_visible')->label('Vidljiva'),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()->visible(fn ($record) => ! $record->products()->exists() && ! $record->children()->exists())]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageCategories::route('/')];
    }
}
