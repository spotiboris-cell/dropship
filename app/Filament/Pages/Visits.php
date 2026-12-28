<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\AdminOnly;
use App\Filament\Widgets\Visits\CountryChart;
use App\Filament\Widgets\Visits\DeviceChart;
use App\Filament\Widgets\Visits\PlaceChart;
use App\Filament\Widgets\Visits\SourceChart;
use App\Filament\Widgets\Visits\StepChart;
use App\Filament\Widgets\Visits\ViewedProducts;
use App\Filament\Widgets\Visits\VisitorChart;
use App\Filament\Widgets\Visits\VisitStats;
use BackedEnum;
use Filament\Notifications\Notification;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\HtmlString;

class Visits extends Dashboard
{
    use AdminOnly;

    protected static string $routePath = '/posjete';

    protected static ?string $title = 'Posjete';

    protected static ?string $navigationLabel = 'Posjete';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-chart-column';

    protected static ?int $navigationSort = -1;

    public function mount(): void
    {
        if (! Schema::hasColumn('visits', 'city')) {
            Notification::make()->warning()->title('Prvo klikni „Završi nadogradnju“ na nadzornoj ploči.')->send();
            $this->redirect(Dashboard::getUrl());
        }
    }

    public function getHeading(): string
    {
        return 'Posjete';
    }

    protected function getHeaderActions(): array
    {
        return [];
    }

    protected function beforeFilters(): array
    {
        return [];
    }

    public function getSubheading(): Htmlable
    {
        // Link na DB-IP je uslov za besplatno korištenje njihovih podataka.
        return new HtmlString('Ista osoba se broji jednom dnevno. Roboti i prijavljeni korisnici administracije se ne broje. Država i grad su približni: <a href="https://db-ip.com" target="_blank" rel="noopener" style="text-decoration:underline">IP Geolocation by DB-IP</a>.');
    }

    public function getWidgets(): array
    {
        return Schema::hasColumn('visits', 'city') ? [VisitStats::class, VisitorChart::class, SourceChart::class, StepChart::class, CountryChart::class, PlaceChart::class, DeviceChart::class, ViewedProducts::class] : [];
    }
}
