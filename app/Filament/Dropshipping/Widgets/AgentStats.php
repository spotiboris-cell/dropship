<?php

namespace App\Filament\Dropshipping\Widgets;

use App\Filament\Concerns\ReadsPeriod;
use App\Filament\Dropshipping\Pages\AgentOrders;
use App\Filament\Dropshipping\Pages\CatalogPage;
use App\Filament\Dropshipping\Pages\PricingPage;
use App\Filament\Dropshipping\Pages\SyncPage;
use App\Services\Dropshipping\Report;
use App\Support\Text;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class AgentStats extends StatsOverviewWidget
{
    use ReadsPeriod;

    protected int|array|null $columns = ['default' => 2, 'md' => 3, 'xl' => 5];

    protected function getStats(): array
    {
        $report = new Report;
        $products = $report->products();
        $orders = $report->orders($this->period());
        $profit = $report->profit($this->period());
        $before = $report->profit($this->period()->previous());
        $number = fn (int $value) => number_format($value, 0, ',', '.');

        return [
            Stat::make('Uvezeni proizvodi', $number($products['total']))->icon('lucide-package')->description('Ukupno u katalogu agenta')->url(CatalogPage::getUrl()),
            Stat::make('Aktivni proizvodi', $number($products['active']))->icon('lucide-package-check')->description('Kupci ih mogu naručiti')->url(CatalogPage::getUrl()),
            Stat::make('Bez zalihe', $number($products['empty']))->icon('lucide-package-x')->description('Prodaja je zaustavljena')->color($products['empty'] ? 'warning' : 'gray')->url(CatalogPage::getUrl()),
            Stat::make('Za sinkronizaciju', $number($products['sync']))->icon('lucide-refresh-cw')->description('Čekaju provjeru dobavljača')->url(SyncPage::getUrl()),
            Stat::make('Za promjenu cijene', $number($products['reprice']))->icon('lucide-badge-percent')->description('Trošak ili pravilo je novo')->url(PricingPage::getUrl()),
            Stat::make('Narudžbe dobavljaču', $number($orders['orders']))->icon('lucide-truck')->description($this->period()->label())->url(AgentOrders::getUrl()),
            Stat::make('Čekaju', $number($orders['waiting']))->icon('lucide-clock')->description($orders['failed'] ? "Treba pregled: {$orders['failed']}" : 'Uplata, odobrenje ili slanje')->color($orders['failed'] ? 'danger' : 'gray')->url(AgentOrders::getUrl()),
            Stat::make('Dobavljači', $number($orders['suppliers']))->icon('lucide-factory')->description('Aktivni'),
            $this->trend(Stat::make('Bruto zarada', Text::km($profit['gross']))->icon('lucide-coins'), $profit['gross'], $before['gross'], 'Bez PDV-a, nabave i dostave'),
            $this->trend(Stat::make('Neto zarada', Text::km($profit['net']))->icon('lucide-wallet'), $profit['net'], $before['net'], 'I bez naknade za plaćanje'),
        ];
    }

    /** Trend se pokazuje samo kad postoje stvarni podaci za oba razdoblja. */
    private function trend(Stat $stat, float $now, float $before, string $text): Stat
    {
        if ($before <= 0 || $now === $before) {
            return $stat->description($text);
        }
        $change = (int) round(($now - $before) / $before * 100);

        return $change >= 0
            ? $stat->description("$change % više nego ranije")->descriptionIcon('lucide-trending-up')->color('success')
            : $stat->description(abs($change).' % manje nego ranije')->descriptionIcon('lucide-trending-down')->color('danger');
    }
}
