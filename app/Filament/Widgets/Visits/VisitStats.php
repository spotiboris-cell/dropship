<?php

namespace App\Filament\Widgets\Visits;

use App\Filament\Concerns\ReadsPeriod;
use App\Services\VisitReport;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class VisitStats extends StatsOverviewWidget
{
    use ReadsPeriod;

    protected int|array|null $columns = ['default' => 2, 'xl' => 4];

    protected function getHeading(): ?string
    {
        return 'Posjete: '.$this->period()->label();
    }

    protected function getStats(): array
    {
        $now = (new VisitReport($this->period()))->totals();
        $before = (new VisitReport($this->period()->previous()))->totals();
        $rate = $now['visitors'] > 0 ? $now['ordered'] / $now['visitors'] * 100 : 0;

        return [
            $this->compare(Stat::make('Posjetitelji', number_format($now['visitors'], 0, ',', '.'))->icon('lucide-users'), $now['visitors'], $before['visitors']),
            $this->compare(Stat::make('Otvorene stranice', number_format($now['views'], 0, ',', '.'))->icon('lucide-eye'), $now['views'], $before['views']),
            Stat::make('Stranica po posjetitelju', number_format($now['depth'], 1, ',', '.'))->icon('lucide-layers'),
            Stat::make('Naručilo', number_format($rate, 1, ',', '.').' %')->icon('lucide-shopping-cart')->description("{$now['ordered']} od {$now['visitors']} posjetitelja"),
        ];
    }

    private function compare(Stat $stat, int $now, int $before): Stat
    {
        if ($before === 0) {
            return $stat->description('Ranije nema podataka');
        }

        $change = (int) round(($now - $before) / $before * 100);

        return match (true) {
            $change > 0 => $stat->description("$change % više")->descriptionIcon('lucide-trending-up')->color('success'),
            $change < 0 => $stat->description(abs($change).' % manje')->descriptionIcon('lucide-trending-down')->color('danger'),
            default => $stat->description('Bez promjene'),
        };
    }
}
