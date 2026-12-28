<?php

namespace App\Filament\Dropshipping\Pages;

use App\Filament\Dropshipping\Concerns\AgentPage;
use App\Filament\Dropshipping\Concerns\SavesSettings;
use App\Models\Dropshipping\AutomationRule;
use App\Models\Dropshipping\Supplier;
use App\Services\Dropshipping\AiOptimizer;
use App\Support\Text;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class AutomationsPage extends Page
{
    use AgentPage;
    use SavesSettings;

    /** Automatizacije koje same objavljuju ili troše novac. */
    private const CONFIRM = [
        AutomationRule::IMPORT => 'Agent će svaki dan sam uvoziti nove proizvode prema filterima ispod. Objava je posebna automatizacija.',
        AutomationRule::AI => 'Svaki novi proizvod se naplaćuje na tvom Claude računu, do dnevnog ograničenja iz Postavki.',
        AutomationRule::PUBLISH => 'Proizvodi koji ispunjavaju sva pravila ispod postaju odmah vidljivi kupcima.',
        AutomationRule::ORDERS => 'Plaćene narudžbe idu odobrenom dobavljaču bez tvoje potvrde.',
    ];

    protected static ?string $slug = 'agent/automatizacije';

    protected static ?string $title = 'Automatizacije';

    protected static ?int $navigationSort = 10;

    protected static string|BackedEnum|null $navigationIcon = 'lucide-workflow';

    protected string $view = 'filament.dropshipping.obrazac';

    public function mount(): void
    {
        $this->fillSettings();
    }

    protected function settingKeys(): array
    {
        return ['max_new_per_day', 'cost_from', 'cost_to', 'only_eu', 'min_rating', 'max_delivery_days', 'min_margin', 'auto_import_filters'];
    }

    protected function getViewData(): array
    {
        return ['top' => 'filament.dropshipping.automatizacije', 'rules' => AutomationRule::get()->keyBy('key'), 'hints' => array_filter([
            AutomationRule::AI => AiOptimizer::isConfigured() ? null : 'Čeka Claude API ključ u .env.',
            AutomationRule::ORDERS => Supplier::where('is_approved', true)->exists() ? null : 'Nijedan dobavljač još nije odobren, pa narudžbe i dalje čekaju tebe.',
        ])];
    }

    public function toggleAction(): Action
    {
        return Action::make('toggle')->size('sm')
            ->label(fn (array $arguments) => $this->isOn($arguments) ? 'Isključi' : 'Uključi')->color(fn (array $arguments) => $this->isOn($arguments) ? 'gray' : 'primary')
            ->requiresConfirmation(fn (array $arguments) => $this->needsConfirmation($arguments))
            ->modalHeading(fn (array $arguments) => 'Uključiti: '.AutomationRule::ALL[$arguments['key'] ?? AutomationRule::IMPORT][0].'?')
            ->modalDescription(fn (array $arguments) => self::CONFIRM[$arguments['key'] ?? ''] ?? null)->modalSubmitActionLabel('Uključi')
            ->action(function (array $arguments) {
                $isOn = ! $this->isOn($arguments);
                AutomationRule::set($arguments['key'] ?? '', $isOn);
                Notification::make()->success()->title(AutomationRule::ALL[$arguments['key']][0].($isOn ? ': uključeno' : ': isključeno'))->send();
            });
    }

    public function form(Schema $schema): Schema
    {
        $currency = Text::currency();

        return $schema->statePath('data')->components([
            Section::make('Sigurnosna pravila')->description('Proizvod koji ne ispunjava sva pravila nikad se ne objavljuje automatski.')->icon('lucide-shield-check')->columns(['default' => 1, 'sm' => 2, 'lg' => 4])->schema([
                TextInput::make('max_new_per_day')->label('Najviše novih na dan')->integer()->minValue(1)->maxValue(5000)->required(),
                TextInput::make('cost_from')->label('Nabavna cijena od')->numeric()->minValue(0)->suffix($currency),
                TextInput::make('cost_to')->label('Nabavna cijena do')->numeric()->minValue(0)->gte('cost_from')->suffix($currency),
                TextInput::make('min_margin')->label('Najmanja marža')->numeric()->minValue(0)->maxValue(90)->required()->suffix('%'),
                TextInput::make('max_delivery_days')->label('Najduža dostava')->integer()->minValue(0)->maxValue(90)->required()->suffix('dana')->helperText('0 znači bez ograničenja.'),
                TextInput::make('min_rating')->label('Najmanja ocjena dobavljača')->numeric()->minValue(0)->maxValue(5)->helperText('CJ ocjenu ne šalje, pa za njega ne vrijedi.'),
                Toggle::make('only_eu')->label('Samo EU skladišta')->inline(false)->helperText('Vrijedi za svaki uvoz i za prodaju.'),
            ]),
            Section::make('Što se uvozi automatski')->description('Kategorije biraš na ekranu Kategorije oznakom „Dozvoljena“ ili „Zabranjena“.')->icon('lucide-cloud-download')->schema([
                TextInput::make('auto_import_filters.keyword')->label('Ključna riječ')->placeholder('Prazno uvozi iz svih dozvoljenih kategorija')->maxLength(200),
                TextInput::make('auto_import_filters.min_stock')->label('Najmanja zaliha')->integer()->minValue(0),
            ])->columns(['default' => 1, 'sm' => 2]),
        ]);
    }

    private function isOn(array $arguments): bool
    {
        return AutomationRule::isOn($arguments['key'] ?? '');
    }

    private function needsConfirmation(array $arguments): bool
    {
        return isset(self::CONFIRM[$arguments['key'] ?? '']) && ! $this->isOn($arguments);
    }
}
