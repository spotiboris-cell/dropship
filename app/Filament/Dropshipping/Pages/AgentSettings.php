<?php

namespace App\Filament\Dropshipping\Pages;

use App\Filament\Dropshipping\Concerns\AgentPage;
use App\Filament\Dropshipping\Concerns\SavesSettings;
use App\Models\Dropshipping\AuditLog;
use App\Models\Dropshipping\Supplier;
use App\Services\Dropshipping\AiOptimizer;
use App\Services\Dropshipping\Backup;
use App\Services\Dropshipping\Settings;
use App\Services\Payments;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Storage;

class AgentSettings extends Page
{
    use AgentPage;
    use SavesSettings;

    protected static ?string $slug = 'agent/postavke';

    protected static ?string $title = 'Postavke agenta';

    protected static ?string $navigationLabel = 'Postavke';

    protected static ?int $navigationSort = 12;

    protected static string|BackedEnum|null $navigationIcon = 'lucide-sliders-horizontal';

    protected string $view = 'filament.dropshipping.obrazac';

    public function mount(): void
    {
        $this->fillSettings();
    }

    protected function settingKeys(): array
    {
        return ['country', 'max_images', 'max_variants', 'require_payment', 'sandbox', 'pay_from_balance', 'max_cost_increase', 'notify_customer', 'prepay_import_tax', 'ai_model', 'ai_daily_limit'];
    }

    protected function getViewData(): array
    {
        return ['top' => 'filament.dropshipping.cron', 'bottom' => 'filament.dropshipping.veze', 'services' => [
            'CJdropshipping' => Supplier::where('status', 'povezan')->exists() ? [true, 'Povezan'] : [false, 'Ključ upiši na ekranu Dobavljači'],
            'Claude (AI)' => AiOptimizer::isConfigured() ? [true, 'Ključ je upisan'] : [false, 'ANTHROPIC_API_KEY u .env'],
            'Stripe (kartice)' => match (true) {
                blank(config('shop.stripe.secret')) => [false, 'STRIPE_SECRET u .env'], blank(config('shop.stripe.webhook_secret')) => [false, 'STRIPE_WEBHOOK_SECRET u .env, adresa: '.route('stripe.webhook')], default => [true, 'Ključevi su upisani'],
            },
            'Uplata na račun' => isset(Payments::methods()[Payments::BANK]) ? [true, 'IBAN je upisan'] : [false, 'IBAN i primatelj u Postavkama trgovine'],
        ]];
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('backup')->label('Preuzmi kopiju podataka')->icon('lucide-download')->color('gray')
            ->action(function () {
                AuditLog::write('kopija podataka preuzeta');

                return Storage::disk('local')->download(app(Backup::class)->run());
            })];
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('Narudžbe')->icon('lucide-truck')->columns(['default' => 1, 'sm' => 2])->schema([
                Toggle::make('sandbox')->label('Probni način')->helperText('Dobavljač prima probnu narudžbu i ne šalje robu. Isključi tek kad probna narudžba prođe.'),
                Toggle::make('require_payment')->label('Šalji samo plaćene narudžbe')->helperText('Preporučeno: dobavljač naplaćuje odmah, a robu ne naplaćuje od kupca.'),
                Toggle::make('pay_from_balance')->label('Plati dobavljaču iz CJ salda')->helperText('Kad je isključeno, narudžbu plaćaš na CJ stranici.'),
                Toggle::make('notify_customer')->label('Pošalji kupcu broj za praćenje'),
                Toggle::make('prepay_import_tax')->label('Plati uvozni PDV unaprijed (IOSS)')->helperText('Za robu izvan EU do 150 €. Kad je isključeno, kupac plaća PDV pri preuzimanju. Dogovori s knjigovođom.'),
                TextInput::make('max_cost_increase')->label('Dozvoljeni rast nabavne cijene')->numeric()->minValue(0)->maxValue(100)->required()->suffix('%')->helperText('Ako cijena poraste više, narudžba čeka tvoj pregled.'),
                Select::make('country')->label('Država dostave')->options(collect(config('dropshipping.eu'))->mapWithKeys(fn (string $code) => [$code => \Locale::getDisplayRegion("-$code", 'hr') ?: $code])->sort()->all())->searchable()->required(),
            ]),
            Section::make('Proizvodi')->icon('lucide-package')->columns(['default' => 1, 'sm' => 2])->schema([
                TextInput::make('max_images')->label('Najviše fotografija po varijanti')->integer()->minValue(1)->maxValue(15)->required(),
                TextInput::make('max_variants')->label('Najviše varijanti po proizvodu')->integer()->minValue(1)->maxValue(200)->required(),
            ]),
            Section::make('AI')->icon('lucide-sparkles')->columns(['default' => 1, 'sm' => 2])->schema([
                Select::make('ai_model')->label('Model')->options(Settings::AI_MODELS)->required()->selectablePlaceholder(false)->helperText('Naplaćuje Anthropic, prema količini teksta.'),
                TextInput::make('ai_daily_limit')->label('Najviše automatskih obrada na dan')->integer()->minValue(0)->maxValue(20000)->required(),
            ]),
        ]);
    }
}
