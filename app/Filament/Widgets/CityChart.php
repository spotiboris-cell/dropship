<?php

namespace App\Filament\Widgets;

class CityChart extends PeriodChart
{
    protected static ?int $sort = 7;

    protected ?string $heading = 'Mjesta s najviše narudžbi';

    protected bool $isHorizontal = true;

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        return $this->bars('Narudžbe', $this->report()->cities());
    }
}
