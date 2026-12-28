<?php

namespace App\Filament\Dropshipping\Pages;

use App\Filament\Dropshipping\Concerns\AgentPage;
use App\Filament\Dropshipping\Concerns\SavesSettings;
use App\Models\Dropshipping\ProductSyncLog;
use App\Models\Dropshipping\SupplierProduct;
use App\Services\Dropshipping\Report;
use App\Services\Dropshipping\Settings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class SyncPage extends Page implements HasTable
{
    use AgentPage;
    use InteractsWithTable;
    use SavesSettings;

    protected static ?string $slug = 'agent/sinkronizacija';

    protected static ?string $title = 'Sinkronizacija zaliha';

    protected static ?int $navigationSort = 7;

    protected static string|BackedEnum|null $navigationIcon = 'lucide-refresh-ccw-dot';

    protected string $view = 'filament.dropshipping.tabela';

    public function mount(): void
    {
        $this->fillSettings();
    }

    protected function settingKeys(): array
    {
        return ['sync_interval', 'stock_buffer', 'verified_stock_only', 'when_out_of_stock', 'overwrite_manual_price', 'overwrite_manual_content'];
    }

    protected function getViewData(): array
    {
        $live = SupplierProduct::whereIn('status', ['objavljen', 'pauziran'])->count();
        // Jedna provjera troši 10 bodova dnevne kvote.
        $possible = intdiv((int) config('dropshipping.cj.points_per_day'), 10);
        $perDay = $live * intdiv(1440, (int) Settings::get('sync_interval'));

        return ['hasForm' => true, 'top' => 'filament.dropshipping.stanje-sinkronizacije', 'live' => $live, 'due' => (new Report)->due()->count(), 'failing' => SupplierProduct::where('sync_failures', '>', 0)->count(), 'last' => SupplierProduct::max('synced_at'), 'days' => $perDay > $possible ? $live / max(1, $possible) : null];
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('syncAll')->label('Sinkroniziraj sve')->icon('lucide-refresh-cw')->requiresConfirmation()
            ->modalDescription('Svi objavljeni proizvodi idu na provjeru kod dobavljača, onoliko brzo koliko dopušta njegova kvota.')
            ->action(function () {
                $count = SupplierProduct::whereIn('status', ['objavljen', 'pauziran'])->update(['synced_at' => null]);
                Notification::make()->success()->title("Na provjeru čeka $count proizvoda.")->send();
            })];
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('Pravila sinkronizacije')->icon('lucide-sliders-horizontal')->collapsible()->columns(['default' => 1, 'sm' => 2, 'lg' => 3])->schema([
                Select::make('sync_interval')->label('Koliko često')->options(Settings::INTERVALS)->required()->selectablePlaceholder(false)->helperText('Kad kvota nije dovoljna, provjere se same prorijede.'),
                TextInput::make('stock_buffer')->label('Sigurnosna zaliha')->integer()->minValue(0)->maxValue(1000)->required()->suffix('kom.')->helperText('Oduzima se od zalihe dobavljača.'),
                Select::make('when_out_of_stock')->label('Kad nestane robe')->options(['nedostupan' => 'Označi kao nedostupno', 'sakrij' => 'Sakrij dok se ne vrati'])->required()->selectablePlaceholder(false),
                Toggle::make('verified_stock_only')->label('Računaj samo zalihu u CJ skladištu')->helperText('Zaliha tvornice nije provjerena.'),
                Toggle::make('overwrite_manual_price')->label('Mijenjaj i ručno upisane cijene'),
                Toggle::make('overwrite_manual_content')->label('Mijenjaj i ručno uređene tekstove'),
            ]),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table->heading('Promjene kod dobavljača')
            ->query(fn () => ProductSyncLog::query()->with('supplierProduct'))
            ->columns([
                TextColumn::make('created_at')->label('Kada')->dateTime('d. m. Y. H:i')->sortable(),
                TextColumn::make('product')->label('Proizvod')->state(fn (ProductSyncLog $record) => $record->supplierProduct?->displayName())->limit(50)->wrap(),
                TextColumn::make('sku')->label('SKU')->searchable(),
                TextColumn::make('field')->label('Podatak')->badge()->color('gray')->formatStateUsing(fn ($state) => ProductSyncLog::FIELDS[$state] ?? $state),
                TextColumn::make('old')->label('Prije')->placeholder('—')->limit(40),
                TextColumn::make('new')->label('Poslije')->placeholder('—')->limit(40)->weight('medium'),
            ])
            ->filters([SelectFilter::make('field')->label('Podatak')->options(ProductSyncLog::FIELDS)])
            ->defaultSort('id', 'desc')->emptyStateHeading('Još nema promjena')->emptyStateDescription('Ovdje se vidi svaka promjena cijene, zalihe, varijante i statusa.');
    }
}
