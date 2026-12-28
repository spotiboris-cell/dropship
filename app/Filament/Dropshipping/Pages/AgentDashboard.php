<?php

namespace App\Filament\Dropshipping\Pages;

use App\Filament\Dropshipping\Concerns\AgentPage;
use App\Filament\Dropshipping\Widgets\AgentStats;
use App\Filament\Dropshipping\Widgets\BestSellersChart;
use App\Filament\Dropshipping\Widgets\CategoryProfitChart;
use App\Filament\Dropshipping\Widgets\ImportsChart;
use App\Filament\Dropshipping\Widgets\LatestProblems;
use App\Filament\Dropshipping\Widgets\SalesChart;
use App\Filament\Pages\Dashboard;
use App\Models\Dropshipping\SupplierProduct;
use App\Services\Dropshipping\Module;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\View;

class AgentDashboard extends Dashboard
{
    use AgentPage;

    protected static string $routePath = 'agent';

    protected static ?string $slug = 'agent';

    protected static ?string $title = 'Dropshipping Agent';

    protected static ?string $navigationLabel = 'Dashboard';

    protected static ?int $navigationSort = 1;

    protected static string|BackedEnum|null $navigationIcon = 'lucide-bot';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('sync')->label('Sinkroniziraj')->icon('lucide-refresh-cw')->color('gray')
                ->action(function () {
                    $count = SupplierProduct::whereIn('status', ['objavljen', 'pauziran'])->update(['synced_at' => null]);
                    Notification::make()->success()->title($count ? "Na provjeru čeka $count proizvoda." : 'Nema objavljenih proizvoda za provjeru.')->body($count ? 'Provjera kreće u roku od jedne minute.' : null)->send();
                }),
            Action::make('import')->label('Uvezi proizvode')->icon('lucide-cloud-download')->url(ImportPage::getUrl()),
        ];
    }

    protected function beforeFilters(): array
    {
        return Module::isReady() ? [View::make('filament.dropshipping.status')->viewData(['isAgent' => true]), View::make('filament.dropshipping.cron')] : [];
    }

    public function getWidgets(): array
    {
        return Module::isReady() ? [AgentStats::class, SalesChart::class, ImportsChart::class, CategoryProfitChart::class, BestSellersChart::class, LatestProblems::class] : [];
    }
}
