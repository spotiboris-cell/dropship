<?php

namespace App\Filament\Dropshipping\Pages;

use App\Filament\Dropshipping\Concerns\AgentPage;
use App\Models\Dropshipping\Supplier;
use App\Models\Dropshipping\SupplierCategory;
use App\Models\Dropshipping\SupplierImport;
use App\Services\Dropshipping\ExchangeRate;
use App\Services\Dropshipping\Importer;
use App\Services\Dropshipping\ImportPlan;
use App\Services\Dropshipping\Settings;
use App\Services\Dropshipping\Suppliers\SupplierException;
use App\Services\Dropshipping\Suppliers\Suppliers;
use App\Support\Text;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Illuminate\Support\Facades\Cache;

class ImportPage extends Page
{
    use AgentPage;

    protected static ?string $slug = 'agent/uvoz';

    protected static ?string $title = 'Uvoz proizvoda';

    protected static ?int $navigationSort = 3;

    protected static string|BackedEnum|null $navigationIcon = 'lucide-cloud-download';

    protected string $view = 'filament.dropshipping.uvoz';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** @var array{items: array, total: int, pages: int, is_partial: bool}|null */
    public ?array $preview = null;

    public int $previewPage = 1;

    /** @var string[] */
    public array $selected = [];

    public function mount(): void
    {
        $this->form->fill(['wanted' => 200, 'sort' => 'popular', 'countries' => ($supplier = Supplier::orderBy('id')->first())?->isConnected() ? Importer::countries($supplier) : [], 'categories' => [], 'supplier' => $supplier?->id]);
    }

    public function form(Schema $schema): Schema
    {
        $currency = Text::currency();

        return $schema->statePath('data')->components([
            Section::make('Što tražiš?')->icon('lucide-search')->columns(['default' => 1, 'sm' => 2, 'xl' => 4])->schema([
                Select::make('supplier')->label('Dobavljač')->options(fn () => Supplier::where('is_active', true)->pluck('name', 'id'))->required()->selectablePlaceholder(false),
                TextInput::make('keyword')->label('Ključna riječ')->placeholder('npr. wireless mouse')->helperText('Dobavljač pretražuje engleske nazive.')->maxLength(200),
                Select::make('categories')->label('Kategorije dobavljača')->multiple()->searchable()->maxItems(20)
                    ->getSearchResultsUsing(fn (string $search) => SupplierCategory::where('path', 'like', '%'.addcslashes($search, '%_\\').'%')->orderBy('path')->limit(50)->pluck('path', 'external_id')->all())
                    ->getOptionLabelsUsing(fn (array $values) => SupplierCategory::whereIn('external_id', $values)->pluck('path', 'external_id')->all())
                    ->helperText(fn () => SupplierCategory::exists() ? null : 'Popis kategorija preuzmi na ekranu Dobavljači.'),
                Select::make('countries')->label('Skladište')->multiple()->options(fn () => $this->warehouses())->placeholder('Sva skladišta')
                    ->hintAction(Action::make('eu')->label('Samo EU')->action(fn ($set) => $set('countries', array_values(array_intersect(array_keys($this->warehouses()), config('dropshipping.eu')))))),
                TextInput::make('cost_from')->label('Nabavna cijena od')->numeric()->minValue(0)->suffix($currency),
                TextInput::make('cost_to')->label('Nabavna cijena do')->numeric()->minValue(0)->suffix($currency),
                TextInput::make('min_stock')->label('Najmanja zaliha')->integer()->minValue(0)->placeholder('npr. 20'),
                TextInput::make('wanted')->label('Najviše novih proizvoda')->integer()->minValue(1)->maxValue(Importer::MAX)->required()->helperText('Do '.number_format(Importer::MAX, 0, ',', '.').'. Dijeli se ravnomjerno na izabrane kategorije i skladišta.'),
                Select::make('sort')->label('Prvo uvezi')->options(Importer::SORTS)->required()->selectablePlaceholder(false)->helperText('CJ ne objavljuje broj prodaja, samo koliko je puta proizvod objavljen u trgovinama.'),
            ]),
        ]);
    }

    public function search(int $page = 1): void
    {
        $this->form->getState();
        $this->previewPage = max(1, $page);

        try {
            $total = $page > 1 ? $this->preview['total'] ?? null : null;
            $this->preview = app(Importer::class)->preview($this->supplier(), $this->filters(), $this->previewPage);
            $this->preview['total'] = $total ?? $this->preview['total'];
        } catch (SupplierException|\RuntimeException $e) {
            Notification::make()->danger()->persistent()->title($e->getMessage())->send();
        }
        $page > 1 ?: $this->selected = [];
    }

    public function importSelected(): void
    {
        $ids = array_values(array_unique(array_filter($this->selected, 'is_string')));
        if ($ids === []) {
            Notification::make()->warning()->title('Prvo označi proizvode.')->send();

            return;
        }

        $this->begin(['ids' => $ids], count($ids));
        $this->selected = [];
    }

    public function importAllAction(): Action
    {
        return Action::make('importAll')->label('Uvezi sve iz pretrage')->icon('lucide-cloud-download')->color('gray')->requiresConfirmation()
            ->modalHeading('Uvesti sve proizvode iz ove pretrage?')
            ->modalDescription(function () {
                $count = min((int) ($this->data['wanted'] ?? 0), $this->preview['total'] ?? 0);
                $hours = $count * 10 / max(1, config('dropshipping.cj.points_per_day')) * 24;
                $time = $hours < 1 ? 'manje od sata' : ($hours < 48 ? 'oko '.ceil($hours).' h' : 'oko '.ceil($hours / 24).' dana');

                return 'Do '.number_format($count, 0, ',', '.')." novih proizvoda. Uz dnevnu kvotu dobavljača to traje $time i radi u pozadini. Proizvodi se ne objavljuju dok ih ne pregledaš.";
            })
            ->modalSubmitActionLabel('Pokreni uvoz')
            ->action(fn () => $this->begin($this->filters(), (int) $this->data['wanted']));
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->planAction(),
            Action::make('byId')->label('Uvezi po adresi ili šifri')->icon('lucide-link')->color('gray')
                ->modalDescription('Upiši jednu ili više adresa proizvoda s CJ stranice, šifri (SKU) ili ID-jeva, svaku u novi red.')
                ->modalSubmitActionLabel('Uvezi')
                ->schema([Textarea::make('ids')->label('Proizvodi')->rows(6)->required()->maxLength(60000)])
                ->action(function (array $data) {
                    $ids = array_slice(array_values(array_unique(array_filter(array_map('trim', preg_split('/[\s,;]+/', $data['ids']))))), 0, 2000);
                    $this->begin(['ids' => $ids], count($ids));
                }),
        ];
    }

    private function planAction(): Action
    {
        $supplier = fn (): ?Supplier => Supplier::where('is_active', true)->where('status', Supplier::CONNECTED)->first();

        return Action::make('plan')->label('Početni plan')->icon('lucide-list-checks')->color('gray')->modalWidth(Width::FourExtraLarge)
            ->visible(fn () => $supplier() !== null)
            ->modalHeading('Uvoz po kategorijama')
            ->modalDescription(fn () => SupplierCategory::exists()
                ? 'Za svaki red nastaje kategorija u webshopu i poseban uvoz. Proizvodi se ne objavljuju dok ih ne pregledaš. '.(Settings::get('only_eu') ? 'Uvozi se samo roba na zalihi u EU, a ako je nema dovoljno, uvoz pokaže koliko nedostaje.' : 'Uvozi se iz svih skladišta, jer je na ekranu Automatizacije isključeno „Samo EU skladišta“.')
                : 'Prvo preuzmi kategorije na ekranu Dobavljači, pa će se grupe ispuniti same.')
            ->modalSubmitActionLabel('Pokreni uvoz')
            ->fillForm(fn () => ['rows' => app(ImportPlan::class)->preset($supplier()), 'sort' => 'popular', 'min_stock' => 20])
            ->schema([
                Repeater::make('rows')->hiddenLabel()->columns(['default' => 1, 'md' => 4])->addActionLabel('Dodaj kategoriju')->minItems(1)->maxItems(12)->reorderable(false)
                    ->itemLabel(fn (array $state) => $state['name'] ?? null)->schema([
                        TextInput::make('name')->label('Kategorija u webshopu')->required()->maxLength(190)->columnSpan(['md' => 3]),
                        TextInput::make('wanted')->label('Proizvoda')->integer()->minValue(1)->maxValue(500)->required(),
                        Select::make('groups')->label('Grupe dobavljača')->multiple()->searchable()->required()->options(fn () => app(ImportPlan::class)->groups($supplier()))->columnSpanFull(),
                        TextInput::make('skip')->label('Preskoči potkategorije koje sadrže')->helperText('Engleske riječi odvojene zarezom.')->maxLength(500)->columnSpanFull(),
                    ]),
                Grid::make(['default' => 1, 'sm' => 2])->schema([
                    TextInput::make('min_stock')->label('Najmanja zaliha')->integer()->minValue(0),
                    Select::make('sort')->label('Prvo uvezi')->options(Importer::SORTS)->required()->selectablePlaceholder(false),
                ]),
            ])
            ->action(function (array $data) use ($supplier) {
                $empty = app(ImportPlan::class)->start($supplier(), $data['rows'], ['min_stock' => $data['min_stock'], 'sort' => $data['sort']]);
                $empty === []
                    ? Notification::make()->success()->title('Uvoz je pokrenut.')->body('Radi u pozadini, možeš zatvoriti stranicu.')->send()
                    : Notification::make()->warning()->persistent()->title('Dio plana nije pokrenut')->body('Nema nijedne potkategorije za: '.implode(', ', $empty).'.')->send();
            });
    }

    public function stop(int $id): void
    {
        app(Importer::class)->stop(SupplierImport::findOrFail($id));
    }

    public function resume(int $id): void
    {
        app(Importer::class)->resume(SupplierImport::findOrFail($id));
    }

    protected function getViewData(): array
    {
        $imports = SupplierImport::with('supplier')->latest('id')->limit(8)->get();

        return ['imports' => $imports, 'isBusy' => $imports->contains(fn (SupplierImport $import) => $import->isOpen()), 'isConnected' => Supplier::where('status', Supplier::CONNECTED)->exists(), 'rate' => ExchangeRate::rate()];
    }

    private function begin(array $filters, int $wanted): void
    {
        app(Importer::class)->start($this->supplier(), $filters, $wanted);
        Notification::make()->success()->title('Uvoz je pokrenut.')->body('Radi u pozadini, možeš zatvoriti stranicu.')->send();
    }

    private function filters(): array
    {
        return array_intersect_key($this->data, array_flip(['keyword', 'categories', 'countries', 'cost_from', 'cost_to', 'min_stock', 'sort']));
    }

    private function supplier(): Supplier
    {
        return Supplier::where('is_active', true)->findOrFail($this->data['supplier'] ?? 0);
    }

    /** @return array<string, string> */
    private function warehouses(): array
    {
        $supplier = Supplier::where('status', Supplier::CONNECTED)->first();
        $codes = $supplier ? Cache::remember("dropshipping-skladista-$supplier->id", 86400, fn () => rescue(fn () => Suppliers::for($supplier)->warehouses(), null, false)) : null;

        return collect($codes ?? ['CN', 'US', 'DE', 'FR', 'IT', 'ES', 'PL', 'CZ'])->mapWithKeys(fn (string $code) => [$code => \Locale::getDisplayRegion("-$code", 'hr') ?: $code])->sort()->all();
    }
}
