<?php

namespace App\Filament\Resources\Products;

use App\Enums\ProductStatus;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ImportProducts;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Models\Category;
use App\Models\Label;
use App\Models\Product;
use App\Services\Dropshipping\Module;
use App\Support\ProductSafety;
use App\Support\Text;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\TextInputColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use UnitEnum;

class ProductResource extends Resource
{
    protected static ?string $model = Product::class;

    protected static ?string $modelLabel = 'proizvod';

    protected static ?string $pluralModelLabel = 'Proizvodi';

    protected static string|UnitEnum|null $navigationGroup = 'Katalog';

    protected static ?int $navigationSort = 1;

    protected static string|BackedEnum|null $navigationIcon = 'lucide-package';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Osnovno')->columns(2)->columnSpanFull()->schema([
                TextInput::make('name')->label('Naziv')->required()->maxLength(250)->columnSpanFull(),
                TextInput::make('slug')->label('Adresa (slug)')->required()->alphaDash()->unique()->maxLength(250),
                TextInput::make('sku')->label('Šifra')->required()->unique()->maxLength(50),
                Select::make('brand_id')->label('Marka')->relationship('brand', 'name')->searchable()->preload(),
                Select::make('category_id')->label('Kategorija')->required()->searchable()
                    ->options(fn () => self::categoryOptions()),
                Textarea::make('description')->label('Opis')->rows(4)->columnSpanFull(),
            ]),
            Section::make('Prodaja')->columns(2)->columnSpanFull()->schema([
                TextInput::make('price')->label('Cijena ('.Text::currency().')')->numeric()->minValue(0)->maxValue(99999)->required()
                    ->helperText('Proizvod s cijenom 0 ostaje skriven.'),
                TextInput::make('sale_price')->label('Akcijska cijena ('.Text::currency().')')->numeric()->minValue(0.01)->lt('price')
                    ->helperText(fn (?Product $record) => $record?->isOnSale() && ! $record->isDiscounted()
                        ? 'Naplaćuje se, ali se ne prikazuje kao sniženje, jer nije niža od najniže cijene u 30 dana prije nje.'
                        : 'Ostavi prazno ako nije na akciji. Kao sniženje se prikazuje samo ako je niža od najniže cijene u prethodnih 30 dana.'),
                TextInput::make('stock')->label('Zaliha')->integer()->minValue(0)->maxValue(100000)->default(config('shop.default_stock'))->required()
                    ->hiddenOn('edit'),
                TextInput::make('warranty_months')->label('Jamstvo (mjeseci)')->integer()->minValue(0)->maxValue(120)->default(config('shop.default_warranty_months'))->required(),
                Select::make('status')->label('Status')->options(ProductStatus::class)->default(ProductStatus::Active)->required(),
                Select::make('labels')->label('Oznake u trgovini')->relationship('labels', 'name')->multiple()->preload(),
            ]),
            Section::make('Fotografije')->columnSpanFull()->schema([
                Repeater::make('images')->hiddenLabel()->relationship()->orderColumn('position')->defaultItems(0)->grid(3)
                    ->addActionLabel('Dodaj fotografiju')->schema([
                        FileUpload::make('path')->hiddenLabel()->image()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                            ->disk('public')->directory('proizvodi')->maxSize(4096)->required(),
                    ]),
            ]),
            Section::make('Oznake i modeli')->columnSpanFull()->collapsed()->schema([
                Repeater::make('codes')->hiddenLabel()->relationship()->defaultItems(0)->grid(3)->addActionLabel('Dodaj oznaku')
                    ->schema([TextInput::make('code')->label('Oznaka')->required()->distinct()->maxLength(100)]),
            ]),
            Section::make('Sigurnost proizvoda')->description('Prikazuje se kupcima na stranici proizvoda.')->columns(2)->columnSpanFull()->collapsed()
                ->visible(fn () => ProductSafety::isReady())->schema(ProductSafety::fields()),
            Section::make('Google i interne bilješke')->columns(2)->columnSpanFull()->collapsed()->schema([
                TextInput::make('seo_title')->label('Naslov za Google')->maxLength(190),
                TextInput::make('seo_description')->label('Opis za Google')->maxLength(190),
                Textarea::make('review_note')->label('Za provjeru (kupci ne vide)')->columnSpanFull(),
            ]),
        ]);
    }

    /** Brzi pregled sa strane, otvara se klikom na red u tabeli. */
    public static function infolist(Schema $schema): Schema
    {
        $km = fn ($state) => Text::km($state);

        return $schema->components([
            ImageEntry::make('images.path')->hiddenLabel()->disk('public')->imageSize(96)->limit(5)->limitedRemainingText()
                ->visible(fn (Product $record) => $record->images->isNotEmpty())->columnSpanFull(),
            Section::make('Prodaja')->columns(['default' => 2, 'sm' => 3])->columnSpanFull()->schema([
                TextEntry::make('status')->label('Status')->badge(),
                TextEntry::make('price')->label('Cijena')->formatStateUsing($km),
                TextEntry::make('sale_price')->label('Akcijska cijena')->placeholder('Nema')->formatStateUsing($km),
                TextEntry::make('lowest_price')->label('Najniža u 30 dana prije akcije')->placeholder('Nije poznata')->formatStateUsing($km)->visible(fn (Product $record) => $record->isOnSale()),
                TextEntry::make('stock')->label('Zaliha')->suffix(' kom.')->color(fn ($state) => $state > 0 ? null : 'danger'),
                TextEntry::make('sold_count')->label('Prodano')->suffix(' kom.'),
                TextEntry::make('warranty_months')->label('Jamstvo')->suffix(' mj.'),
            ]),
            Section::make('Podaci')->columns(['default' => 1, 'sm' => 2])->columnSpanFull()->schema([
                TextEntry::make('sku')->label('Šifra')->copyable()->copyMessage('Šifra je kopirana'),
                TextEntry::make('brand.name')->label('Marka')->placeholder('Bez marke'),
                TextEntry::make('categories.name')->label('Kategorije')->placeholder('Bez kategorije'),
                TextEntry::make('labels.name')->label('Oznake u trgovini')->placeholder('Nema'),
                TextEntry::make('description')->label('Opis')->placeholder('Nema opisa')->columnSpanFull()->formatStateUsing(fn (string $state) => new HtmlString(nl2br(e($state), false))),
                TextEntry::make('review_note')->label('Za provjeru (kupci ne vide)')->columnSpanFull()->visible(fn (Product $record) => filled($record->review_note)),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['mainImage', 'categories']))
            ->columns([
                ImageColumn::make('mainImage.path')->label('')->disk('public')->imageSize(44)->defaultImageUrl(asset('css/bez-fotografije.svg')),
                TextColumn::make('name')->label('Naziv')->searchable(['name', 'sku'])->sortable()->wrap()->extraAttributes(['style' => 'min-width: 16rem'])->description(fn (Product $record) => $record->sku),
                TextColumn::make('category')->label('Kategorija')->state(fn (Product $record) => $record->primaryCategory()?->name)->placeholder('Bez kategorije')->color('gray')->toggleable(),
                TextInputColumn::make('price')->label('Cijena ('.Text::currency().')')->rules(fn (Product $record) => ['required', 'numeric', 'max:99999', 'min:'.($record->sale_price !== null ? $record->sale_price + 0.01 : 0)])->sortable(),
                TextInputColumn::make('sale_price')->label('Akcija ('.Text::currency().')')->rules(fn (Product $record) => ['nullable', 'numeric', 'min:0.01', 'lt:'.$record->price]),
                TextInputColumn::make('stock')->label('Zaliha')->rules(['required', 'integer', 'min:0', 'max:100000'])->sortable()
                    ->updateStateUsing(function (Product $record, $state) {
                        $record->setStock((int) $state, auth()->id());

                        return $record->stock;
                    }),
                TextColumn::make('status')->label('Status')->badge(),
                TextColumn::make('review_note')->label('Za provjeru')->wrap()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->searchPlaceholder('Naziv ili šifra')
            ->filters([
                SelectFilter::make('status')->label('Status')->options(ProductStatus::class),
                SelectFilter::make('category')->label('Kategorija')->searchable()->options(fn () => self::categoryOptions())
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'], fn ($q, $id) => $q->whereHas('categories', fn ($q) => $q->whereKey($id)))),
                SelectFilter::make('brand')->label('Marka')->relationship('brand', 'name')->searchable()->preload(),
                Filter::make('no_price')->label('Bez cijene')->query(fn (Builder $query) => $query->where('price', '<=', 0)),
                Filter::make('review')->label('Za provjeru')->query(fn (Builder $query) => $query->whereNotNull('review_note')),
                Filter::make('no_photo')->label('Bez fotografije')->query(fn (Builder $query) => $query->doesntHave('images')),
                Filter::make('no_stock')->label('Nema na zalihi')->query(fn (Builder $query) => $query->where('stock', 0)),
                Filter::make('main')->label('Samo glavni proizvodi')->query(fn (Builder $query) => Module::isReady() ? $query->whereNull('variant_of_id') : $query),
                Filter::make('sale')->label('Na akciji')->query(fn (Builder $query) => $query->onSale()),
            ])
            ->filtersFormColumns(['default' => 1, 'sm' => 2])
            ->filtersFormWidth(Width::TwoExtraLarge)
            ->recordUrl(null)
            ->recordAction('view')
            ->recordActions([
                ViewAction::make()->iconButton()->slideOver()->modalWidth(Width::ExtraLarge)
                    ->modalHeading(fn (Product $record) => $record->name)->modalDescription(fn (Product $record) => $record->sku)
                    ->extraModalFooterActions([
                        Action::make('open')->label('Uredi proizvod')->icon('lucide-pencil')->url(fn (Product $record) => self::getUrl('edit', ['record' => $record])),
                        Action::make('shop')->label('Pogledaj u trgovini')->icon('lucide-external-link')->color('gray')
                            ->visible(fn (Product $record) => $record->status === ProductStatus::Active)->url(fn (Product $record) => $record->url())->openUrlInNewTab(),
                    ]),
                EditAction::make()->iconButton(),
            ])
            ->toolbarActions([
                BulkAction::make('show')->label('Prikaži u trgovini')->icon('lucide-eye')->action(fn (Collection $records) => $records->each->update(['status' => ProductStatus::Active]))->deselectRecordsAfterCompletion(),
                BulkAction::make('hide')->label('Sakrij')->icon('lucide-eye-off')->color('gray')->requiresConfirmation()->action(fn (Collection $records) => $records->each->update(['status' => ProductStatus::Hidden]))->deselectRecordsAfterCompletion(),
                BulkAction::make('feature')->label('Istakni na početnoj')->icon('lucide-star')->color('gray')->action(function (Collection $records) {
                    Label::firstOrCreate(['slug' => 'istaknuto'], ['name' => 'Istaknuto'])->products()->syncWithoutDetaching($records->modelKeys());
                })->deselectRecordsAfterCompletion(),
            ])
            ->emptyStateHeading('Nema proizvoda')
            ->emptyStateDescription('Promijeni pretragu ili filtere, ili dodaj novi proizvod.')
            ->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProducts::route('/'),
            'import' => ImportProducts::route('/import'),
            'create' => CreateProduct::route('/create'),
            'edit' => EditProduct::route('/{record}/edit'),
        ];
    }

    /** @return array<int, string> */
    public static function categoryOptions(): array
    {
        return Category::with('parent')->get()
            ->mapWithKeys(fn ($c) => [$c->id => $c->parent ? "{$c->parent->name}: $c->name" : $c->name])->sort()->all();
    }
}
