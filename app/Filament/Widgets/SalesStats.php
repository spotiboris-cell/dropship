<?php

namespace App\Filament\Widgets;

use App\Filament\Concerns\ReadsPeriod;
use App\Services\SalesReport;
use App\Support\Text;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class SalesStats extends StatsOverviewWidget
{
    use ReadsPeriod;

    protected static ?int $sort = 2;

    protected int|array|null $columns = ['default' => 2, 'xl' => 4];

    protected function getHeading(): ?string
    {
        return 'Prodaja: '.$this->period()->label();
    }

    protected function getStats(): array
    {
        $now = $this->report()->totals();
        $before = (new SalesReport($this->period()->previous()))->totals();

        return [
            $this->stat('Promet', 'lucide-wallet', Text::km($now['revenue']), $now['revenue'], $before['revenue']),
            $this->stat('Narudžbe', 'lucide-shopping-bag', (string) $now['orders'], $now['orders'], $before['orders']),
            $this->stat('Prosječna narudžba', 'lucide-receipt', Text::km($now['average']), $now['average'], $before['average']),
            $this->stat('Prodano komada', 'lucide-package-check', (string) $now['pieces'], $now['pieces'], $before['pieces']),
        ];
    }

    private function stat(string $label, string $icon, string $value, float $now, float $before): Stat
    {
        $stat = Stat::make($label, $value)->icon($icon);

        if ($before <= 0) {
            return $stat->description('Ranije nema prodaje');
        }

        $change = (int) round(($now - $before) / $before * 100);

        return match (true) {
            $change > 0 => $stat->description("$change % više")->descriptionIcon('lucide-trending-up')->color('success'),
            $change < 0 => $stat->description(abs($change).' % manje')->descriptionIcon('lucide-trending-down')->color('danger'),
            default => $stat->description('Bez promjene'),
        };
    }
}
