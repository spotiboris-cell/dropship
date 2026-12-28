<?php

namespace App\Filament\Widgets;

class OrdersChart extends PeriodChart
{
    protected static ?int $sort = 4;

    protected ?string $heading = 'Broj narudžbi';

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        return $this->bars('Narudžbe', $this->period()->group($this->report()->dailyOrders()));
    }
}
