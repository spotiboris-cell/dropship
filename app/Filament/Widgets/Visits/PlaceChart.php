<?php

namespace App\Filament\Widgets\Visits;

use App\Filament\Widgets\PeriodChart;
use App\Services\VisitReport;

class PlaceChart extends PeriodChart
{
    protected ?string $heading = 'Gradovi u Hrvatskoj';

    protected bool $isHorizontal = true;

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        return $this->bars('Posjetitelji', (new VisitReport($this->period()))->cities());
    }
}
