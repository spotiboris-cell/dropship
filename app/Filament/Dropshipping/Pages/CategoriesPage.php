<?php

namespace App\Filament\Dropshipping\Pages;

use App\Filament\Dropshipping\Concerns\AgentPage;
use App\Filament\Resources\Products\ProductResource;
use App\Models\Dropshipping\AuditLog;
use App\Models\Dropshipping\SupplierCategory;
use App\Models\Dropshipping\SupplierProduct;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Tables\Columns\SelectColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Koja kategorija dobavljača ide u koju kategoriju webshopa, i šta se smije automatski uvoziti. */
class CategoriesPage extends Page implements HasTable
{
    use AgentPage;
    use InteractsWithTable;

    private const RULES = [SupplierCategory::ALLOWED => 'Dozvoljena', SupplierCategory::FORBIDDEN => 'Zabranjena'];

    protected static ?string $slug = 'agent/kategorije';

    protected static ?string $title = 'Kategorije';

    protected static ?int $navigationSort = 5;

    protected static string|BackedEnum|null $navigationIcon = 'lucide-folder-tree';

    protected string $view = 'filament.dropshipping.tabela';

    public function getSubheading(): string
    {
        return 'Poveži kategorije dobavljača s kategorijama webshopa. Čim jednu označiš kao dozvoljenu, automatika koristi samo dozvoljene.';
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => SupplierCategory::query()->with(['supplier', 'category'])->withCount('products'))
            ->columns([
                TextColumn::make('path')->label('Kategorija dobavljača')->searchable()->sortable()->wrap()->description(fn (SupplierCategory $record) => $record->supplier->name),
                TextColumn::make('category.name')->label('Kategorija u webshopu')->placeholder('Nije povezana')->badge()->color('gray')->action($this->mapAction()),
                SelectColumn::make('rule')->label('Automatika')->options(self::RULES)->placeholder('Bez pravila')
                    ->afterStateUpdated(fn (SupplierCategory $record, $state) => AuditLog::write('pravilo kategorije', $record->path, ['pravilo' => $state])),
                TextColumn::make('products_count')->label('Uvezeno')->sortable(),
            ])
            ->filters([
                Filter::make('used')->label('S uvezenim proizvodima')->query(fn (Builder $query) => $query->has('products'))->default(fn () => SupplierProduct::exists()),
                Filter::make('unmapped')->label('Nije povezana')->query(fn (Builder $query) => $query->whereNull('category_id')),
                SelectFilter::make('rule')->label('Automatika')->options(self::RULES),
            ])
            ->recordActions([$this->mapAction('mapButton')])
            ->toolbarActions([
                BulkAction::make('mapMany')->label('Poveži s kategorijom')->icon('lucide-link')->schema(self::mapSchema())
                    ->action(fn (Collection $records, array $data) => $records->each(fn (SupplierCategory $record) => $this->map($record, $data)))->deselectRecordsAfterCompletion(),
                BulkAction::make('ruleMany')->label('Pravilo automatike')->icon('lucide-shield-check')->color('gray')
                    ->schema([Select::make('rule')->label('Pravilo')->options(self::RULES)->placeholder('Bez pravila')])
                    ->action(function (Collection $records, array $data) {
                        SupplierCategory::whereKey($records->modelKeys())->update(['rule' => $data['rule']]);
                        AuditLog::write('pravilo kategorije', "Kategorija: {$records->count()}", ['pravilo' => $data['rule']]);
                    })->deselectRecordsAfterCompletion(),
            ])
            ->defaultSort('path')
            ->emptyStateHeading('Nema kategorija')->emptyStateDescription('Preuzmi popis kategorija dobavljača ili ukloni filter.')
            ->emptyStateActions([Action::make('goSuppliers')->label('Dobavljači')->url(SuppliersPage::getUrl())]);
    }

    private function mapAction(string $name = 'map'): Action
    {
        return Action::make($name)->label('Poveži')->icon('lucide-link')->color('gray')->modalHeading(fn (SupplierCategory $record) => $record->path)
            ->fillForm(fn (SupplierCategory $record) => ['category_id' => $record->category_id])->schema(self::mapSchema())
            ->action(fn (SupplierCategory $record, array $data) => $this->map($record, $data));
    }

    private static function mapSchema(): array
    {
        return [Select::make('category_id')->label('Kategorija u webshopu')->options(fn () => ProductResource::categoryOptions())->searchable()->placeholder('Nije povezana')];
    }

    private function map(SupplierCategory $category, array $data): void
    {
        $category->update(['category_id' => $data['category_id']]);
        // Druga kategorija može imati drugu maržu.
        SupplierProduct::where('supplier_category_id', $category->id)->whereNull('category_id')->update(['needs_reprice' => true]);
        AuditLog::write('kategorija povezana', $category->path, ['kategorija' => $data['category_id']]);
    }
}
