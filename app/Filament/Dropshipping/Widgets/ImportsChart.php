<?php

namespace App\Filament\Dropshipping\Widgets;

use App\Filament\Widgets\PeriodChart;
use App\Services\Dropshipping\Report;

class ImportsChart extends PeriodChart
{
    protected ?string $heading = 'Uvezeni proizvodi';

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        return $this->bars('Uvezeno', (new Report)->dailyImports($this->period()));
    }
}
