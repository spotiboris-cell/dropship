<?php

namespace App\Filament\Dropshipping\Widgets;

use App\Filament\Widgets\PeriodChart;
use App\Services\Dropshipping\Report;

class SalesChart extends PeriodChart
{
    protected ?string $heading = 'Prodaja dropshipping proizvoda';

    protected bool $isMoney = true;

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        return $this->bars('Prodaja', (new Report)->dailyRevenue($this->period()));
    }
}
