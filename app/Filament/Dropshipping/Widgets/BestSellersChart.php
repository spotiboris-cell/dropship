<?php

namespace App\Filament\Dropshipping\Widgets;

use App\Filament\Widgets\PeriodChart;
use App\Services\Dropshipping\Report;
use Illuminate\Support\Str;

class BestSellersChart extends PeriodChart
{
    protected ?string $heading = 'Najprodavaniji proizvodi';

    protected ?string $description = 'Prodano komada.';

    protected bool $isHorizontal = true;

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        return $this->bars('Prodano', (new Report)->bestSellers($this->period())->mapWithKeys(fn ($v, $name) => [Str::limit($name, 24) => $v]));
    }
}
