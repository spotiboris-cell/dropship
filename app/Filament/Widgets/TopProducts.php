<?php

namespace App\Filament\Widgets;

use App\Filament\Concerns\ReadsPeriod;
use App\Filament\Resources\Products\ProductResource;
use App\Support\Text;
use Filament\Widgets\Widget;

class TopProducts extends Widget
{
    use ReadsPeriod;

    protected static ?int $sort = 8;

    protected string $view = 'filament.product-list';

    protected function getViewData(): array
    {
        return [
            'heading' => 'Najprodavaniji proizvodi',
            'empty' => 'U ovom razdoblju nema prodaje.',
            'rows' => $this->report()->products()->map(fn ($p) => [
                'name' => $p->name,
                'url' => $p->product_id ? ProductResource::getUrl('edit', ['record' => $p->product_id]) : null,
                'value' => "$p->pieces kom.",
                'note' => Text::km($p->revenue),
            ]),
        ];
    }
}
