<?php

namespace App\Filament\Widgets\Visits;

use App\Filament\Widgets\PeriodChart;
use App\Services\VisitReport;

class VisitorChart extends PeriodChart
{
    protected ?string $heading = 'Posjetitelji';

    protected int|string|array $columnSpan = 'full';

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        return $this->bars('Posjetitelji', $this->period()->group((new VisitReport($this->period()))->daily()));
    }
}
