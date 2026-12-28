<?php

namespace App\Filament\Dropshipping\Widgets;

use App\Filament\Widgets\PeriodChart;
use App\Services\Dropshipping\Report;
use Illuminate\Support\Str;

class CategoryProfitChart extends PeriodChart
{
    protected ?string $heading = 'Zarada po kategorijama';

    protected ?string $description = 'Procjena poslije PDV-a, nabave, dostave i naknade za plaćanje.';

    protected bool $isMoney = true;

    protected bool $isHorizontal = true;

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        return $this->bars('Zarada', (new Report)->categories($this->period())->mapWithKeys(fn ($v, $name) => [Str::limit($name, 20) => $v]));
    }
}
