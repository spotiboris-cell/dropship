<?php

namespace App\Filament\Pages;

use App\Enums\OlxAdStatus;
use App\Enums\ProductStatus;
use App\Filament\Concerns\AdminOnly;
use App\Filament\Resources\Products\ProductResource;
use App\Models\Brand;
use App\Models\Category;
use App\Models\OlxAd;
use App\Models\OlxProposal;
use App\Services\OlxSync;
use App\Support\Shop;
use App\Support\Text;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Throwable;
use UnitEnum;

/** Novi oglasi iz OLX trgovine i njihovo dodavanje u webshop. */
class OlxAds extends Page implements HasTable
{
    use AdminOnly {
        canAccess as private isAdmin;
    }
    use InteractsWithTable;

    /** Hosting prekida duge zahtjeve, pa se uvoz radi u kratkim koracima. */
    private const STEP_SECONDS = 5;

    protected static ?string $slug = 'olx';

    protected static ?string $title = 'OLX oglasi';

    protected static string|UnitEnum|null $navigationGroup = 'Katalog';

    protected static ?int $navigationSort = 2;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowPath;

    protected string $view = 'filament.olx-ads';

    /** Stranica se vidi tek kad je u Postavkama upisana OLX trgovina. */
    public static function canAccess(): bool
    {
        return self::isAdmin() && Shop::olxAddress() !== null;
    }

    public function mount(): void
    {
        if (! self::isInstalled()) {
            Notification::make()->warning()->title('Prvo klikni „Završi nadogradnju“ na nadzornoj ploči.')->send();
            $this->redirect(Dashboard::getUrl());
        }
    }

    /** Broj prijedloga koji čekaju odluku. */
    public static function getNavigationBadge(): ?string
    {
        $count = self::isInstalled() ? OlxProposal::where('status', OlxProposal::WAITING)->count() : 0;

        return $count ? (string) $count : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Prijedlozi novih marki i kategorija';
    }

    public function createProposalAction(): Action
    {
        return Action::make('createProposal')->label('Kreiraj')->size('sm')
            ->modalHeading(fn (array $arguments) => $this->proposal($arguments)->isBrand() ? 'Nova marka' : 'Nova kategorija')
            ->modalSubmitActionLabel('Kreiraj')
            ->fillForm(fn (array $arguments) => ['name' => $this->proposal($arguments)->label()])
            ->schema(fn (array $arguments) => [
                TextInput::make('name')->label('Naziv')->required()->maxLength(100),
                Select::make('parent')->label('Gdje se nalazi')->required()->visible(! $this->proposal($arguments)->isBrand())
                    ->options(fn () => [0 => 'Nova glavna kategorija, vidi se u meniju'] + Category::whereNull('parent_id')->where('is_visible', true)->orderBy('position')->get()->mapWithKeys(fn (Category $c) => [$c->id => "Podkategorija u: $c->name"])->all()),
            ])
            ->action(function (array $arguments, array $data) {
                $proposal = $this->proposal($arguments);
                $proposal->isBrand() ? $proposal->createBrand(trim($data['name'])) : $proposal->createCategory(trim($data['name']), (int) $data['parent'] ?: null);
                $this->accepted($proposal, "Kreirano: {$data['name']}");
            });
    }

    public function useExistingAction(): Action
    {
        return Action::make('useExisting')->label('Izaberi postojeću')->size('sm')->color('gray')
            ->modalHeading(fn (array $arguments) => $this->proposal($arguments)->label())
            ->modalDescription('I naredni takvi oglasi će ići na izabrano mjesto.')
            ->modalSubmitActionLabel('Sačuvaj')
            ->schema(fn (array $arguments) => [
                Select::make('target')->label($this->proposal($arguments)->isBrand() ? 'Marka' : 'Kategorija')->required()->searchable()
                    ->options(fn () => $this->proposal($arguments)->isBrand() ? Brand::orderBy('name')->pluck('name', 'id')->all() : ProductResource::categoryOptions()),
            ])
            ->action(function (array $arguments, array $data) {
                $proposal = $this->proposal($arguments);
                $proposal->accept((int) $data['target']);
                $this->accepted($proposal, 'Sačuvano.');
            });
    }

    public function rejectProposalAction(): Action
    {
        return Action::make('rejectProposal')->label('Odbij')->size('sm')->color('gray')->requiresConfirmation()
            ->modalDescription('Ovaj prijedlog se više neće pojavljivati.')
            ->action(fn (array $arguments) => $this->proposal($arguments)->reject());
    }

    public function createBrandsAction(): Action
    {
        return Action::make('createBrands')->label('Kreiraj sve marke')->size('sm')->color('gray')->requiresConfirmation()
            ->modalDescription(fn () => self::waitingBrands()->pluck('name')->join(', '))
            ->visible(fn () => self::waitingBrands()->count() > 1)
            ->action(function () {
                $brands = self::waitingBrands()->get();
                $brands->each(fn (OlxProposal $proposal) => $proposal->createBrand($proposal->name));
                Notification::make()->success()->title("Kreirano marki: {$brands->count()}")->body('Oglase koji su ih čekali uvezi dugmetom „Uvezi sve poznate“.')->send();
            });
    }

    private static function waitingBrands(): Builder
    {
        return OlxProposal::where('status', OlxProposal::WAITING)->where('type', OlxProposal::BRAND)->orderBy('name');
    }

    private function accepted(OlxProposal $proposal, string $title): void
    {
        $waiting = $proposal->ads()->whereNull('product_id')->count();
        Notification::make()->success()->title($title)
            ->body($waiting ? "Oglasa koji su ovo čekali: $waiting. Uvezi ih dugmetom „Uvezi sve poznate“." : null)->send();
    }

    private function proposal(array $arguments): OlxProposal
    {
        return OlxProposal::where('status', OlxProposal::WAITING)->findOrFail($arguments['id'] ?? 0);
    }

    private static function isInstalled(): bool
    {
        return Schema::hasTable('olx_proposals');
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => OlxAd::query()->with('product'))
            ->columns([
                TextColumn::make('title')->label('Oglas na OLX-u')->searchable()->sortable()->wrap()->extraAttributes(['style' => 'min-width: 16rem'])
                    ->url(fn (OlxAd $record) => $record->link(), shouldOpenInNewTab: true)->description(fn (OlxAd $record) => $record->note),
                TextColumn::make('price')->label('OLX cijena')->sortable()->placeholder('Na upit')->formatStateUsing(fn ($state) => Text::shortKm($state)),
                TextColumn::make('status')->label('Status')->badge(),
                TextColumn::make('product.sku')->label('U webshopu')->placeholder('Ne')
                    ->url(fn (OlxAd $record) => $record->product ? ProductResource::getUrl('edit', ['record' => $record->product]) : null)
                    ->description(fn (OlxAd $record) => $record->product ? ($record->product->status === ProductStatus::Hidden ? 'Skriven' : Text::shortKm($record->product->currentPrice())) : null),
                TextColumn::make('created_at')->label('Pronađen')->dateTime('d. m. Y. H:i')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(OlxAdStatus::class),
            ])
            ->recordActions([
                Action::make('add')->label('Dodaj u webshop')->requiresConfirmation()
                    ->modalDescription('Preuzimaju se naziv, cijena, opis i fotografije s OLX-a.')
                    ->visible(fn (OlxAd $record) => $record->canBeAdded())
                    ->action(fn (OlxAd $record) => $this->add(collect([$record]))),
                Action::make('ignore')->label('Zanemari')->color('gray')
                    ->visible(fn (OlxAd $record) => $record->status === OlxAdStatus::New)
                    ->action(fn (OlxAd $record) => $record->update(['status' => OlxAdStatus::Ignored])),
            ])
            ->toolbarActions([
                BulkAction::make('addSelected')->label('Dodaj izabrane u webshop')->requiresConfirmation()
                    ->modalDescription('Odjednom se dodaje najviše '.OlxSync::BATCH.' artikala. Preuzimanje može trajati do jedne minute.')
                    ->action(fn (Collection $records) => $this->add($records))->deselectRecordsAfterCompletion(),
            ])
            ->defaultSort('olx_id', 'desc')
            ->emptyStateHeading('Nema oglasa');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('auto')->color('gray')
                ->label(fn () => OlxSync::state()['auto'] ? 'Isključi automatsko dodavanje' : 'Uključi automatsko dodavanje')
                ->action(function () {
                    $auto = ! OlxSync::state()['auto'];
                    OlxSync::remember(['auto' => $auto]);
                    Notification::make()->success()->title($auto ? 'Automatsko dodavanje je uključeno.' : 'Automatsko dodavanje je isključeno.')->send();
                }),
            Action::make('import')->label('Uvezi sve poznate')->color('gray')->visible(fn () => ! OlxSync::isImporting())
                ->modalHeading('Uvezi sve oglase s poznatom kategorijom i markom')
                ->modalDescription(fn () => 'Pregledaće se oglasi kojih nema u webshopu: '.OlxAd::importable()->count().'. Uvoze se samo oni čiju kategoriju i marku webshop već ima, i odmah su vidljivi kupcima. Nove marke i kategorije dobijaš kao prijedloge.')
                ->modalSubmitActionLabel('Pokreni uvoz')
                ->schema([Toggle::make('unbranded')->label('Uvezi i oglase bez marke u nazivu')->helperText('Kategorija i tada mora biti poznata.')])
                ->action(fn (array $data) => OlxSync::startImport((bool) $data['unbranded'])),
            Action::make('check')->label('Provjeri OLX sada')->requiresConfirmation()
                ->modalDescription('Čitaju se najnoviji oglasi, a novi se odmah dodaju u webshop.')
                ->action(fn () => $this->check()),
        ];
    }

    protected function getViewData(): array
    {
        $state = OlxSync::state();
        $checkedAt = $state['checked_at'] ? Carbon::parse($state['checked_at'])->timezone(config('app.timezone')) : null;

        return $state + [
            'proposals' => self::isInstalled() ? OlxProposal::where('status', OlxProposal::WAITING)->orderByDesc('type')->orderBy('name')->get()->each(fn (OlxProposal $proposal) => $proposal->setRelation('ads', $proposal->ads()->get()))
                ->sortBy(fn (OlxProposal $proposal) => [! $proposal->isBrand(), -$proposal->ads->count()])->values() : collect(),
            'checkedAt' => $checkedAt,
            'isLate' => $state['auto'] && (! $checkedAt || $checkedAt->lt(now()->subHours(3))),
            'command' => '/usr/local/bin/ea-php85 '.base_path('artisan').' shop:olx >/dev/null 2>&1',
        ];
    }

    /** Poziva se iz stranice dok uvoz traje. */
    public function importStep(): void
    {
        app(OlxSync::class)->importStep(self::STEP_SECONDS);
    }

    public function stopImport(): void
    {
        if ($import = OlxSync::state()['import']) {
            OlxSync::remember(['import' => ['is_done' => true] + $import]);
        }
    }

    private function check(): void
    {
        try {
            $count = app(OlxSync::class)->run(isQuick: true);
        } catch (Throwable $e) {
            Notification::make()->danger()->persistent()->title('Provjera nije uspjela')->body(OlxSync::state()['error'] ?? $e->getMessage())->send();

            return;
        }

        $this->report($count, $count ? "Novih oglasa: {$count['found']}. " : '');
    }

    /** @param Collection<int, OlxAd> $ads */
    private function add(Collection $ads): void
    {
        $ads = $ads->filter(fn (OlxAd $ad) => $ad->canBeAdded());
        $left = max(0, $ads->count() - OlxSync::BATCH);

        $this->report(app(OlxSync::class)->addMany($ads->take(OlxSync::BATCH)), '', $left);
    }

    /** @param array{added: int, linked: int, failed: int}|null $count */
    private function report(?array $count, string $start, int $left = 0): void
    {
        if ($count === null) {
            Notification::make()->warning()->title('Provjera već radi. Pokušaj za nekoliko minuta.')->send();

            return;
        }

        $body = $start."Dodano: {$count['added']}. Već u webshopu: {$count['linked']}. Nije uspjelo: {$count['failed']}.".($left ? " Preostalo: $left, izaberi ih ponovo." : '');
        $notification = Notification::make()->title('Gotovo')->body($body)->persistent();
        ($count['failed'] ? $notification->warning() : $notification->success())->send();
    }
}
