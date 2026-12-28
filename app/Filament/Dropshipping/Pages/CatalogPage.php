<?php

namespace App\Filament\Dropshipping\Pages;

use App\Enums\Dropshipping\SupplierProductStatus as Status;
use App\Filament\Dropshipping\Concerns\AgentPage;
use App\Filament\Resources\Products\ProductResource;
use App\Jobs\Dropshipping\OptimizeProduct;
use App\Jobs\Dropshipping\PublishProduct;
use App\Models\Dropshipping\AuditLog;
use App\Models\Dropshipping\ProductAiOptimization;
use App\Models\Dropshipping\ProductPriceRule;
use App\Models\Dropshipping\SupplierProduct;
use App\Services\Dropshipping\AiOptimizer;
use App\Services\Dropshipping\Catalog;
use App\Services\Dropshipping\Publisher;
use App\Services\Dropshipping\Suppliers\Suppliers;
use App\Support\ProductSafety;
use App\Support\Text;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class CatalogPage extends Page implements HasTable
{
    use AgentPage;
    use InteractsWithTable;

    protected static ?string $slug = 'agent/katalog';

    protected static ?string $title = 'Katalog proizvoda';

    protected static ?int $navigationSort = 4;

    protected static string|BackedEnum|null $navigationIcon = 'lucide-package-search';

    protected string $view = 'filament.dropshipping.tabela';

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => SupplierProduct::query()->with(['supplier', 'category', 'supplierCategory.category', 'latestOptimization'])->withCount(['variants' => fn ($q) => $q->where('is_active', true)]))
            ->columns([
                ImageColumn::make('photo')->label('')->state(fn (SupplierProduct $record) => $record->image())->imageSize(44)->extraImgAttributes(['loading' => 'lazy', 'referrerpolicy' => 'no-referrer', 'alt' => '', 'style' => 'border-radius:.5rem;object-fit:cover']),
                TextColumn::make('original_name')->label('Naziv')->state(fn (SupplierProduct $record) => $record->displayName())->limit(60)->wrap()->sortable()->weight('medium')
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(fn ($q) => $q->where('name', 'like', $like = '%'.addcslashes($search, '%_\\').'%')->orWhere('original_name', 'like', $like)->orWhere('sku', 'like', $like)->orWhere('supplier_product_id', $search)->orWhereRelation('variants', 'sku', 'like', $like)))
                    ->description(fn (SupplierProduct $record) => $record->problem ?? ($record->duplicate_of_id ? 'Vjerojatni duplikat' : null))->extraAttributes(['style' => 'min-width:11rem']),
                TextColumn::make('sku')->label('SKU')->sortable()->copyable()->description(fn (SupplierProduct $record) => $record->variants_count > 1 ? "$record->variants_count varijanti" : null),
                TextColumn::make('supplier.name')->label('Dobavljač')->description(fn (SupplierProduct $record) => $record->ship_from ? "Skladište $record->ship_from" : null)->toggleable(),
                TextColumn::make('shop_category')->label('Kategorija')->state(fn (SupplierProduct $record) => $record->category?->name ?? $record->supplierCategory?->category?->name)->placeholder('Nije izabrana')->wrap()->toggleable(),
                TextColumn::make('cost_min')->label('Trošak')->sortable()->placeholder('—')->formatStateUsing(fn ($state) => Text::km($state))->tooltip('Nabavna cijena, dostava i carina'),
                TextColumn::make('price_min')->label('Cijena')->sortable()->placeholder('—')->formatStateUsing(fn ($state) => Text::km($state))->weight('medium'),
                TextColumn::make('margin_min')->label('Marža')->sortable()->placeholder('—')->formatStateUsing(fn ($state) => number_format((float) $state, 0).' %')->badge()
                    ->color(fn ($state) => $state >= 30 ? 'success' : ($state >= 15 ? 'warning' : 'danger'))->action($this->marginAction())->tooltip('Klikni za promjenu marže'),
                TextColumn::make('stock')->label('Zaliha')->sortable()->numeric(thousandsSeparator: '.')->color(fn ($state) => $state > 0 ? null : 'danger'),
                TextColumn::make('status')->label('Status')->badge()->sortable(),
                TextColumn::make('synced_at')->label('Provjeren')->since()->sortable()->placeholder('Čeka')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(Status::class)->multiple(),
                SelectFilter::make('supplier')->label('Dobavljač')->relationship('supplier', 'name'),
                SelectFilter::make('category')->label('Kategorija')->searchable()->options(fn () => ProductResource::categoryOptions())
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $id) => $q->where(fn ($q) => $q->where('category_id', $id)->orWhere(fn ($q) => $q->whereNull('category_id')->whereRelation('supplierCategory', 'category_id', $id))))),
                SelectFilter::make('ship_from')->label('Skladište')->options(fn () => SupplierProduct::whereNotNull('ship_from')->distinct()->orderBy('ship_from')->pluck('ship_from', 'ship_from')->all()),
                Filter::make('range')->columns(2)->columnSpanFull()->schema([
                    TextInput::make('cost_from')->label('Trošak od')->numeric(), TextInput::make('cost_to')->label('Trošak do')->numeric(),
                    TextInput::make('margin_from')->label('Marža od (%)')->numeric(), TextInput::make('margin_to')->label('Marža do (%)')->numeric(),
                ])->query(fn (Builder $query, array $data) => $query
                    ->when($data['cost_from'] ?? null, fn ($q, $v) => $q->where('cost_min', '>=', $v))->when($data['cost_to'] ?? null, fn ($q, $v) => $q->where('cost_min', '<=', $v))
                    ->when($data['margin_from'] ?? null, fn ($q, $v) => $q->where('margin_min', '>=', $v))->when($data['margin_to'] ?? null, fn ($q, $v) => $q->where('margin_min', '<=', $v)))
                    ->indicateUsing(fn (array $data) => collect(['cost_from' => 'Trošak od', 'cost_to' => 'Trošak do', 'margin_from' => 'Marža od', 'margin_to' => 'Marža do'])->filter(fn ($l, $k) => filled($data[$k] ?? null))->map(fn ($l, $k) => "$l {$data[$k]}")->values()->all()),
                Filter::make('available')->label('Na zalihi')->query(fn (Builder $query) => $query->where('stock', '>', 0)),
                Filter::make('eu')->label('EU skladište')->query(fn (Builder $query) => $query->whereIn('ship_from', config('dropshipping.eu'))),
                Filter::make('untranslated')->label('Bez hrvatskog naziva')->query(fn (Builder $query) => $query->whereNull('name')),
                Filter::make('uncategorised')->label('Bez kategorije')->query(fn (Builder $query) => $query->whereNull('category_id')->whereDoesntHave('supplierCategory', fn ($q) => $q->whereNotNull('category_id'))),
                Filter::make('unsafe')->label('Bez podataka o sigurnosti')->visible(fn () => ProductSafety::isReady())
                    ->query(fn (Builder $query) => $query->where(fn ($q) => collect(ProductSafety::FIELDS)->keys()->each(fn (string $field) => $q->orWhereNull($field)))),
                Filter::make('problem')->label('Treba pregled')->query(fn (Builder $query) => $query->where(fn ($q) => $q->whereNotNull('problem')->orWhereNotNull('duplicate_of_id'))),
                Filter::make('reprice')->label('Čeka novu cijenu')->query(fn (Builder $query) => $query->where('needs_reprice', true)),
            ])
            ->filtersFormColumns(['default' => 1, 'sm' => 2])->filtersFormWidth(Width::TwoExtraLarge)
            ->recordAction('view')
            ->recordActions([
                $this->viewAction(),
                ActionGroup::make([
                    Action::make('publish')->label('Objavi')->icon('lucide-circle-play')->visible(fn (SupplierProduct $record) => in_array($record->status, [Status::Imported, Status::Paused], true))
                        ->action(fn (SupplierProduct $record) => $this->publish($record)),
                    Action::make('pause')->label('Pauziraj')->icon('lucide-circle-pause')->visible(fn (SupplierProduct $record) => $record->isPublished())
                        ->action(function (SupplierProduct $record) {
                            app(Publisher::class)->pause($record);
                            AuditLog::write('proizvod pauziran', $record->sku);
                            Notification::make()->success()->title('Proizvod je sakriven u webshopu.')->send();
                        }),
                    $this->editAction(),
                    $this->safetyAction(),
                    $this->marginAction('marginMenu'),
                    Action::make('sync')->label('Sinkroniziraj sada')->icon('lucide-refresh-cw')
                        ->action(fn (SupplierProduct $record) => $this->attempt(fn () => app(Catalog::class)->sync($record, Suppliers::for($record->supplier)->urgent()), 'Podaci dobavljača su osvježeni.')),
                    Action::make('unique')->label('Nije duplikat')->icon('lucide-copy')->visible(fn (SupplierProduct $record) => $record->duplicate_of_id !== null)
                        ->action(fn (SupplierProduct $record) => $record->update(['duplicate_of_id' => null])),
                    Action::make('delete')->label('Ukloni iz agenta')->icon('lucide-trash-2')->color('danger')->requiresConfirmation()
                        ->visible(fn (SupplierProduct $record) => ! $record->variants()->whereNotNull('product_id')->exists())
                        ->modalDescription('Briše uvezene podatke. Proizvod možeš kasnije ponovo uvesti. Objavljeni proizvodi se ne brišu, nego pauziraju.')
                        ->action(function (SupplierProduct $record) {
                            AuditLog::write('proizvod uklonjen', $record->sku);
                            $record->delete();
                        }),
                ]),
            ])
            ->toolbarActions([
                BulkAction::make('publishMany')->label('Objavi')->icon('lucide-circle-play')->requiresConfirmation()
                    ->modalDescription('Prije objave se za svaki proizvod provjere zaliha i cijena. Oni koji ne ispunjavaju uvjete ostaju neobjavljeni, s razlogom ispod naziva.')
                    ->action(function (Collection $records) {
                        $records->reject->isPublished()->each(fn (SupplierProduct $record) => PublishProduct::dispatch($record->id));
                        $this->queued($records->count());
                    })->deselectRecordsAfterCompletion(),
                BulkAction::make('optimizeMany')->label('AI obrada')->icon('lucide-sparkles')->color('gray')->requiresConfirmation()
                    ->modalDescription('Claude pravi hrvatski naziv, opis i SEO tekst. Svaki proizvod se naplaćuje na tvom Claude računu. Prijedlozi čekaju tvoj pregled.')
                    ->action(function (Collection $records) {
                        if (! AiOptimizer::isConfigured()) {
                            Notification::make()->warning()->title('Claude API ključ nije upisan u .env.')->send();

                            return;
                        }
                        $records->each(fn (SupplierProduct $record) => self::optimize($record));
                        $this->queued($records->count());
                    })->deselectRecordsAfterCompletion(),
                BulkActionGroup::make([
                    BulkAction::make('pauseMany')->label('Pauziraj')->icon('lucide-circle-pause')->requiresConfirmation()
                        ->action(fn (Collection $records) => $records->filter->isPublished()->each(fn (SupplierProduct $record) => app(Publisher::class)->pause($record)))->deselectRecordsAfterCompletion(),
                    BulkAction::make('categoryMany')->label('Promijeni kategoriju')->icon('lucide-folder-tree')
                        ->schema([Select::make('category_id')->label('Kategorija')->options(fn () => ProductResource::categoryOptions())->searchable()->required()])
                        ->action(fn (Collection $records, array $data) => $records->each->update(['category_id' => $data['category_id'], 'needs_reprice' => true]))->deselectRecordsAfterCompletion(),
                    BulkAction::make('safetyMany')->label('Podaci o sigurnosti')->icon('lucide-shield-check')->visible(fn () => ProductSafety::isReady())
                        ->modalDescription('Isti podaci upisuju se u sve označene proizvode. Prazna polja ostaju kakva jesu.')->modalSubmitActionLabel('Spremi')->schema(ProductSafety::fields())
                        ->action(fn (Collection $records, array $data) => $records->each(fn (SupplierProduct $record) => $this->saveSafety($record, array_filter($data, 'filled'))))->deselectRecordsAfterCompletion(),
                    BulkAction::make('marginMany')->label('Promijeni maržu')->icon('lucide-percent')->modalSubmitActionLabel('Spremi')->schema(self::marginSchema())
                        ->action(fn (Collection $records, array $data) => $records->each(fn (SupplierProduct $record) => $this->saveMargin($record, $data)))->deselectRecordsAfterCompletion(),
                    BulkAction::make('syncMany')->label('Sinkroniziraj')->icon('lucide-refresh-cw')
                        ->action(function (Collection $records) {
                            SupplierProduct::whereKey($records->modelKeys())->update(['synced_at' => null]);
                            $this->queued($records->count());
                        })->deselectRecordsAfterCompletion(),
                ])->label('Još'),
            ])
            ->defaultSort('id', 'desc')
            ->emptyStateIcon('lucide-package-search')->emptyStateHeading('Nema proizvoda')->emptyStateDescription('Uvezi prve proizvode dobavljača ili promijeni filtere.')
            ->emptyStateActions([Action::make('goImport')->label('Uvezi proizvode')->url(ImportPage::getUrl())]);
    }

    /** Novi prijedlog, osim ako prethodni još čeka. */
    public static function optimize(SupplierProduct $product): void
    {
        if ($product->optimizations()->where('status', ProductAiOptimization::WAITING)->doesntExist()) {
            OptimizeProduct::dispatch($product->optimizations()->create(['status' => ProductAiOptimization::WAITING, 'user_id' => auth()->id()])->id);
        }
    }

    private function viewAction(): Action
    {
        return Action::make('view')->label('Pregled')->icon('lucide-eye')->iconButton()->color('gray')->slideOver()->modalWidth(Width::TwoExtraLarge)
            ->modalHeading(fn (SupplierProduct $record) => $record->displayName())->modalSubmitAction(false)->modalCancelActionLabel('Zatvori')
            ->modalContent(fn (SupplierProduct $record) => view('filament.dropshipping.proizvod', ['product' => $record->load(['variants.product', 'supplier', 'supplierCategory', 'syncLogs' => fn ($q) => $q->limit(12)]), 'blockers' => app(Publisher::class)->blockers($record)]))
            ->extraModalFooterActions(fn (SupplierProduct $record) => array_filter([
                in_array($record->status, [Status::Imported, Status::Paused], true) ? Action::make('publishFromView')->label('Objavi')->action(fn () => $this->publish($record))->cancelParentActions() : null,
            ]));
    }

    private function editAction(): Action
    {
        return Action::make('edit')->label('Uredi tekst i kategoriju')->icon('lucide-pencil')->slideOver()->modalWidth(Width::TwoExtraLarge)
            ->fillForm(fn (SupplierProduct $record) => ['name' => $record->name ?? '', 'category_id' => $record->shopCategoryId()] + $record->only(['description', 'seo_title', 'seo_description', 'tags']))
            ->schema([
                TextInput::make('name')->label('Naziv na hrvatskom')->required()->maxLength(240)->helperText(fn (SupplierProduct $record) => "Izvorno: $record->original_name"),
                Select::make('category_id')->label('Kategorija')->options(fn () => ProductResource::categoryOptions())->searchable()->required(),
                Textarea::make('description')->label('Opis')->rows(10)->maxLength(8000),
                TextInput::make('seo_title')->label('SEO naslov')->maxLength(180),
                Textarea::make('seo_description')->label('Meta opis')->rows(2)->maxLength(180),
                TagsInput::make('tags')->label('Oznake')->helperText('Najviše pet.')->rules(['max:5']),
            ])
            ->action(function (SupplierProduct $record, array $data) {
                $record->update($data);
                app(Catalog::class)->reprice($record);
                AuditLog::write('proizvod uređen', $record->sku);
                Notification::make()->success()->title('Spremljeno.')->send();
            });
    }

    private function safetyAction(): Action
    {
        return Action::make('safety')->label('Podaci o sigurnosti')->icon('lucide-shield-check')->slideOver()->modalWidth(Width::TwoExtraLarge)->visible(fn () => ProductSafety::isReady())
            ->modalDescription('Kupac ih mora vidjeti prije kupnje. Bez njih se proizvod ne može objaviti.')->modalSubmitActionLabel('Spremi')
            ->fillForm(fn (SupplierProduct $record) => $record->only(array_keys(ProductSafety::FIELDS)))
            ->schema(array_map(fn (Textarea $field) => $field->required(), ProductSafety::fields()))
            ->action(function (SupplierProduct $record, array $data) {
                $this->saveSafety($record, $data);
                Notification::make()->success()->title('Spremljeno.')->send();
            });
    }

    private function saveSafety(SupplierProduct $product, array $data): void
    {
        if ($data === []) {
            return;
        }

        $product->update($data);
        app(Publisher::class)->refresh($product);
        AuditLog::write('podaci o sigurnosti promijenjeni', $product->sku, $data);
    }

    private function marginAction(string $name = 'margin'): Action
    {
        return Action::make($name)->label('Promijeni maržu')->icon('lucide-percent')->modalSubmitActionLabel('Spremi')->modalWidth(Width::Medium)
            ->modalHeading('Marža ovog proizvoda')->modalDescription('Ovo pravilo ima prednost pred pravilima kategorije, dobavljača i globalnim.')
            ->fillForm(function (SupplierProduct $record) {
                $rule = ProductPriceRule::where('scope', ProductPriceRule::PRODUCT)->where('scope_id', $record->id)->first();

                return ['type' => $rule?->type ?? ProductPriceRule::MARGIN, 'percent' => $rule?->percent];
            })
            ->schema(self::marginSchema())
            ->action(function (SupplierProduct $record, array $data) {
                $this->saveMargin($record, $data);
                Notification::make()->success()->title('Nova cijena: '.($record->refresh()->price_min ? Text::km($record->price_min) : 'nije izračunata'))->body($record->problem)->send();
            });
    }

    private static function marginSchema(): array
    {
        return [
            Select::make('type')->label('Računanje')->options([ProductPriceRule::MARGIN => 'Marža, udio zarade u cijeni', ProductPriceRule::MARKUP => 'Markup, dodatak na trošak'])->default(ProductPriceRule::MARGIN)->required()->selectablePlaceholder(false),
            TextInput::make('percent')->label('Postotak')->numeric()->minValue(0)->maxValue(500)->suffix('%')->helperText('Prazno vraća proizvod na opća pravila.'),
        ];
    }

    private function saveMargin(SupplierProduct $product, array $data): void
    {
        $key = ['scope' => ProductPriceRule::PRODUCT, 'scope_id' => $product->id, 'cost_from' => 0];
        blank($data['percent']) ? ProductPriceRule::where($key)->delete() : ProductPriceRule::updateOrCreate($key, ['type' => $data['type'], 'percent' => $data['percent'], 'is_active' => true]);
        AuditLog::write('marža proizvoda promijenjena', $product->sku, $data);
        app(Catalog::class)->reprice($product);
    }

    private function publish(SupplierProduct $product): void
    {
        if (! $this->attempt(fn () => PublishProduct::dispatchSync($product->id))) {
            return;
        }

        $product->refresh();
        AuditLog::write('objava proizvoda', $product->sku, ['objavljen' => $product->isPublished()]);
        $product->isPublished()
            ? Notification::make()->success()->title('Proizvod je objavljen u webshopu.')->send()
            : Notification::make()->warning()->persistent()->title('Proizvod još nije spreman za objavu')->body(implode(' ', array_unique(app(Publisher::class)->blockers($product))) ?: $product->problem)->send();
    }

    private function queued(int $count): void
    {
        Notification::make()->success()->title("U redu za obradu: $count")->body('Posao radi u pozadini i kreće u roku od jedne minute.')->send();
    }
}
