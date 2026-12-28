<?php

namespace App\Filament\Widgets\Visits;

use App\Filament\Concerns\ReadsPeriod;
use App\Filament\Resources\Products\ProductResource;
use App\Services\VisitReport;
use Filament\Widgets\Widget;

class ViewedProducts extends Widget
{
    use ReadsPeriod;

    protected string $view = 'filament.product-list';

    protected function getViewData(): array
    {
        return [
            'heading' => 'Najgledaniji artikli po broju posjetitelja',
            'empty' => 'U ovom razdoblju nitko nije otvorio artikl.',
            'rows' => (new VisitReport($this->period()))->products()->map(fn ($p) => [
                'name' => $p->name,
                'url' => ProductResource::getUrl('edit', ['record' => $p->id]),
                'value' => "$p->people",
                'note' => "otvoren $p->views puta",
            ]),
        ];
    }
}
