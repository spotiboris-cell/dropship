<?php

namespace App\Filament\Pages;

use App\Support\Period;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class Dashboard extends BaseDashboard
{
    use HasFiltersForm;

    public function filtersForm(Schema $schema): Schema
    {
        $custom = fn (Get $get) => $get('period') === 'datumi';

        return $schema->components([
            Section::make()->columns(3)->columnSpanFull()->schema([
                Select::make('period')->label('Period')->options(Period::OPTIONS)->default('30')->selectablePlaceholder(false),
                DatePicker::make('od')->label('Od')->maxDate(today())->visible($custom),
                DatePicker::make('do')->label('Do')->maxDate(today())->visible($custom),
            ]),
        ]);
    }

    /** Grafovi posjeta imaju svoju stranicu. */
    public function getWidgets(): array
    {
        return array_values(array_filter(parent::getWidgets(), fn ($widget) => ! is_string($widget) || ! str_starts_with($widget, 'App\\Filament\\Widgets\\Visits\\')));
    }

    public function getColumns(): int|array
    {
        return ['default' => 1, 'lg' => 2];
    }
}
