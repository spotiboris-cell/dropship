<?php

namespace App\Filament\Widgets;

use App\Services\SalesReport;

class RevenueChart extends PeriodChart
{
    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    protected ?string $heading = 'Promet';

    protected ?string $description = 'Bez dostave, otkazanih i vraćenih narudžbi. Isprekidano je jednako dugo razdoblje prije odabranog.';

    protected bool $isMoney = true;

    protected bool $hasLegend = true;

    protected function getType(): string
    {
        return 'line';
    }

    protected function getData(): array
    {
        $period = $this->period();
        $now = $period->group($this->report()->dailyRevenue());
        $before = $period->previous();
        $before = array_values($before->group((new SalesReport($before))->dailyRevenue()));
        $points = count($now) > 1 ? 0 : 4;
        $line = ['borderWidth' => 2, 'pointRadius' => $points, 'pointHoverRadius' => 4, 'pointHoverBorderWidth' => 2, 'pointHoverBorderColor' => '#fff'];

        return [
            'labels' => array_keys($now),
            'datasets' => [
                $line + ['label' => 'Odabrano razdoblje', 'data' => array_values($now), 'borderColor' => config('shop.admin_color'), 'backgroundColor' => config('shop.admin_color').'14', 'pointBackgroundColor' => config('shop.admin_color'), 'fill' => true],
                // Mjeseci nisu jednako dugi, pa prethodni period može imati stupac više ili manje.
                ['label' => 'Razdoblje prije toga', 'data' => array_slice(array_pad($before, count($now), 0), 0, count($now)), 'borderColor' => self::GRAY, 'backgroundColor' => self::GRAY, 'pointBackgroundColor' => self::GRAY, 'fill' => false, 'borderDash' => [4, 4], 'borderWidth' => 1.5] + $line,
            ],
        ];
    }
}
