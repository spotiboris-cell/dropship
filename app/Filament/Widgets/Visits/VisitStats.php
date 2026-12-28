<?php

namespace App\Filament\Widgets\Visits;

use App\Filament\Concerns\ReadsPeriod;
use App\Services\VisitReport;
use Filament\Support\Icons\Heroicon;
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
            $this->compare(Stat::make('Posjetioci', number_format($now['visitors'], 0, ',', '.')), $now['visitors'], $before['visitors']),
            $this->compare(Stat::make('Otvorene stranice', number_format($now['views'], 0, ',', '.')), $now['views'], $before['views']),
            Stat::make('Stranica po posjetiocu', number_format($now['depth'], 1, ',', '.')),
            Stat::make('Naručilo', number_format($rate, 1, ',', '.').' %')->description("{$now['ordered']} od {$now['visitors']} posjetilaca"),
        ];
    }

    private function compare(Stat $stat, int $now, int $before): Stat
    {
        if ($before === 0) {
            return $stat->description('Ranije nema podataka');
        }

        $change = (int) round(($now - $before) / $before * 100);

        return match (true) {
            $change > 0 => $stat->description("$change % više")->descriptionIcon(Heroicon::ArrowTrendingUp)->color('success'),
            $change < 0 => $stat->description(abs($change).' % manje')->descriptionIcon(Heroicon::ArrowTrendingDown)->color('danger'),
            default => $stat->description('Bez promjene'),
        };
    }
}
