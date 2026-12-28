<?php

namespace App\Filament\Dropshipping\Pages;

use App\Filament\Dropshipping\Concerns\AgentPage;
use App\Filament\Dropshipping\Concerns\SavesSettings;
use App\Filament\Resources\Products\ProductResource;
use App\Models\Category;
use App\Models\Dropshipping\AuditLog;
use App\Models\Dropshipping\ProductPriceRule as Rule;
use App\Models\Dropshipping\Supplier;
use App\Models\Dropshipping\SupplierProduct;
use App\Services\Dropshipping\Automation;
use App\Services\Dropshipping\ExchangeRate;
use App\Services\Dropshipping\PriceCalculator;
use App\Services\Dropshipping\Settings;
use App\Support\Text;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;

class PricingPage extends Page implements HasTable
{
    use AgentPage;
    use InteractsWithTable;
    use SavesSettings;

    protected static ?string $slug = 'agent/marze';

    protected static ?string $title = 'Marže i cijene';

    protected static ?int $navigationSort = 6;

    protected static string|BackedEnum|null $navigationIcon = 'lucide-badge-percent';

    protected string $view = 'filament.dropshipping.tabela';

    public string $testCost = '10';

    public function mount(): void
    {
        $this->fillSettings();
    }

    protected function getViewData(): array
    {
        return ['hasForm' => true, 'top' => 'filament.dropshipping.kalkulator', 'calculation' => $this->calculate()];
    }

    protected function settingKeys(): array
    {
        return ['usd_rate', 'usd_rate_auto', 'currency_buffer', 'vat_percent', 'payment_percent', 'payment_fixed', 'customs_fee', 'other_costs', 'min_profit', 'min_margin', 'min_price', 'rounding'];
    }

    protected function settingsSaved(array $changes): void
    {
        if (isset($changes['usd_rate'])) {
            Settings::save(['usd_rate_at' => now()->toIso8601String()]);
        }
        if (array_diff(array_keys($changes), ['usd_rate_auto']) !== []) {
            Automation::markForReprice();
        }
    }

    public function form(Schema $schema): Schema
    {
        $money = fn (string $name, string $label) => TextInput::make($name)->label($label)->numeric()->minValue(0)->maxValue(10000)->required()->suffix(Text::currency());
        $percent = fn (string $name, string $label, int $max = 100) => TextInput::make($name)->label($label)->numeric()->minValue(0)->maxValue($max)->required()->suffix('%');

        return $schema->statePath('data')->components([
            Section::make('Troškovi i granice')->description('Sve se uračunava u prodajnu cijenu prije marže.')->icon('lucide-calculator')->collapsible()->columns(['default' => 1, 'sm' => 2, 'lg' => 4])->schema([
                TextInput::make('usd_rate')->label('Tečaj: 1 USD je')->numeric()->minValue(0.1)->maxValue(10)->suffix(Text::currency())->helperText('CJ računa u dolarima.'),
                $percent('currency_buffer', 'Dodatak za promjenu tečaja', 20),
                $percent('vat_percent', 'PDV', 50),
                $money('customs_fee', 'Carina po artiklu izvan EU')->helperText('EU od 1. 7. 2026. naplaćuje 3 € po artiklu u malim pošiljkama. Provjeri s knjigovođom.'),
                $percent('payment_percent', 'Naknada za plaćanje', 20),
                $money('payment_fixed', 'Fiksna naknada za plaćanje'),
                $money('other_costs', 'Ostali troškovi po komadu'),
                Select::make('rounding')->label('Zaokruživanje')->options(Settings::ROUNDING)->required()->selectablePlaceholder(false),
                $money('min_profit', 'Najmanja zarada po komadu'),
                $percent('min_margin', 'Najmanja marža', 90),
                $money('min_price', 'Najmanja prodajna cijena'),
                Toggle::make('usd_rate_auto')->label('Tečaj ECB-a svaki dan')->inline(false),
            ]),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Pravila marže')->description('Za proizvod vrijedi najuže pravilo: proizvod, kategorija, dobavljač, pa globalno. Unutar njega vrijedi najviši prag koji nabavna cijena dostiže.')
            ->query(fn () => Rule::query())
            ->columns([
                TextColumn::make('scope')->label('Vrijedi za')->formatStateUsing(fn (Rule $record) => Rule::SCOPES[$record->scope])->badge()->color('gray')->sortable()
                    ->description(fn (Rule $record) => match ($record->scope) {
                        Rule::CATEGORY => Category::whereKey($record->scope_id)->value('name') ?? 'Kategorija je obrisana',
                        Rule::SUPPLIER => Supplier::whereKey($record->scope_id)->value('name'),
                        Rule::PRODUCT => SupplierProduct::whereKey($record->scope_id)->value('sku') ?? 'Proizvod je uklonjen',
                        default => null,
                    }),
                TextColumn::make('cost_from')->label('Nabavna cijena od')->formatStateUsing(fn ($state) => Text::km($state))->sortable(),
                TextColumn::make('percent')->label('Postotak')->formatStateUsing(fn (Rule $record) => number_format($record->percent, 0).' % '.mb_strtolower(Rule::TYPES[$record->type]))->weight('medium')->sortable(),
                TextColumn::make('min_profit')->label('Najmanja zarada')->placeholder('Opća')->formatStateUsing(fn ($state) => Text::km($state)),
                TextColumn::make('min_price')->label('Najmanja cijena')->placeholder('Opća')->formatStateUsing(fn ($state) => Text::km($state)),
                ToggleColumn::make('is_active')->label('Uključeno')->afterStateUpdated(fn (Rule $record) => $this->changed($record)),
            ])
            ->headerActions([
                Action::make('create')->label('Novo pravilo')->icon('lucide-plus')->schema(self::ruleSchema())->fillForm(['scope' => Rule::GLOBAL, 'type' => Rule::MARGIN, 'cost_from' => 0])
                    ->action(fn (array $data) => $this->changed(Rule::create(self::ruleData($data)))),
            ])
            ->recordActions([
                Action::make('edit')->label('Uredi')->icon('lucide-pencil')->iconButton()->schema(self::ruleSchema())->fillForm(fn (Rule $record) => ['category' => $record->scope_id, 'supplier' => $record->scope_id] + $record->toArray())
                    ->action(function (Rule $record, array $data) {
                        // I proizvodi na koje je pravilo do sada vrijedilo dobivaju novu cijenu.
                        Automation::markForReprice($record);
                        $record->update(self::ruleData($data + ['scope' => $record->scope, 'product' => $record->scope_id]));
                        $this->changed($record);
                    }),
                Action::make('delete')->label('Obriši')->icon('lucide-trash-2')->iconButton()->color('danger')->requiresConfirmation()
                    ->action(function (Rule $record) {
                        $record->delete();
                        $this->changed($record);
                    }),
            ])
            ->defaultSort(fn ($query) => $query->orderByRaw("FIELD(scope, 'globalno', 'dobavljac', 'kategorija', 'proizvod')")->orderBy('scope_id')->orderBy('cost_from'));
    }

    /** @return array<string, mixed>|null */
    private function calculate(): ?array
    {
        $cost = (float) str_replace(',', '.', $this->testCost);
        if (! ExchangeRate::rate() || $cost <= 0 || $cost > 100000) {
            return null;
        }

        $rule = Rule::where('scope', Rule::GLOBAL)->where('is_active', true)->where('cost_from', '<=', $cost)->orderByDesc('cost_from')->first();
        // Unesena je nabavna cijena u eurima, pa se dodatak za tečaj ovdje ne računa ponovo.
        $calculator = app(PriceCalculator::class);

        return $calculator->price($cost / ExchangeRate::toShop(1), 0, 'HR', $rule);
    }

    private function changed(Rule $rule): void
    {
        AuditLog::write('pravilo cijene promijenjeno', Rule::SCOPES[$rule->scope], $rule->only(['scope_id', 'cost_from', 'type', 'percent', 'is_active']));
        $count = Automation::markForReprice($rule);
        Notification::make()->success()->title('Pravilo je spremljeno.')->body($count ? "Nove cijene za $count proizvoda računaju se u pozadini." : null)->send();
    }

    private static function ruleData(array $data): array
    {
        return ['scope_id' => (int) match ($data['scope']) {
            Rule::CATEGORY => $data['category'], Rule::SUPPLIER => $data['supplier'], Rule::PRODUCT => $data['product'], default => 0,
        }] + array_intersect_key($data, array_flip(['scope', 'cost_from', 'type', 'percent', 'min_profit', 'min_price']));
    }

    private static function ruleSchema(): array
    {
        return [
            Select::make('scope')->label('Vrijedi za')->options(array_diff_key(Rule::SCOPES, [Rule::PRODUCT => 1]))->required()->live()->selectablePlaceholder(false)->hidden(fn (?Rule $record) => $record?->scope === Rule::PRODUCT)->helperText('Maržu jednog proizvoda mijenjaš u katalogu.'),
            Select::make('category')->label('Kategorija')->options(fn () => ProductResource::categoryOptions())->searchable()->required()->visible(fn (Get $get) => $get('scope') === Rule::CATEGORY),
            Select::make('supplier')->label('Dobavljač')->options(fn () => Supplier::pluck('name', 'id'))->required()->visible(fn (Get $get) => $get('scope') === Rule::SUPPLIER),
            TextInput::make('cost_from')->label('Nabavna cijena od')->numeric()->minValue(0)->required()->suffix(Text::currency())
                ->unique(Rule::class, 'cost_from', ignorable: fn (?Rule $record) => $record, modifyRuleUsing: fn (Unique $rule, Get $get, ?Rule $record) => $rule->where('scope', $get('scope') ?? $record?->scope)->where('scope_id', (int) match ($get('scope') ?? $record?->scope) {
                    Rule::CATEGORY => $get('category'), Rule::SUPPLIER => $get('supplier'), Rule::PRODUCT => $record?->scope_id, default => 0,
                }))->validationMessages(['unique' => 'Za ovaj prag pravilo već postoji.']),
            Select::make('type')->label('Računanje')->options([Rule::MARGIN => 'Marža: udio zarade u cijeni bez PDV-a', Rule::MARKUP => 'Markup: dodatak na ukupan trošak'])->required()->selectablePlaceholder(false),
            TextInput::make('percent')->label('Postotak')->numeric()->minValue(0)->maxValue(500)->required()->suffix('%'),
            TextInput::make('min_profit')->label('Najmanja zarada')->numeric()->minValue(0)->suffix(Text::currency())->helperText('Prazno koristi opću granicu.'),
            TextInput::make('min_price')->label('Najmanja prodajna cijena')->numeric()->minValue(0)->suffix(Text::currency()),
        ];
    }
}
