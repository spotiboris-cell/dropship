<?php

namespace App\Filament\Concerns;

use App\Services\SalesReport;
use App\Support\Period;
use Filament\Widgets\Concerns\InteractsWithPageFilters;

trait ReadsPeriod
{
    use InteractsWithPageFilters;

    protected function period(): Period
    {
        return Period::fromFilters($this->pageFilters);
    }

    protected function report(): SalesReport
    {
        return new SalesReport($this->period());
    }
}
