<?php

namespace App\Filament\Widgets;

use Illuminate\Support\Str;

class CategoryChart extends PeriodChart
{
    protected static ?int $sort = 6;

    protected ?string $heading = 'Promet po kategorijama';

    protected bool $isMoney = true;

    protected bool $isHorizontal = true;

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        return $this->bars('Promet', $this->report()->categories()->mapWithKeys(fn ($v, $name) => [Str::limit($name, 20) => $v]));
    }
}
