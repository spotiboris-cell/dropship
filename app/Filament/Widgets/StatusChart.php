<?php

namespace App\Filament\Widgets;

class StatusChart extends PeriodChart
{
    protected static ?int $sort = 5;

    protected ?string $heading = 'Narudžbe po statusu';

    protected bool $isHorizontal = true;

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        return $this->bars('Narudžbe', $this->report()->statuses());
    }
}
