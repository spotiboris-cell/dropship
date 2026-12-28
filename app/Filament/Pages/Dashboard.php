<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Products\ProductResource;
use App\Support\Period;
use App\Support\Shop;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;

class Dashboard extends BaseDashboard
{
    use HasFiltersForm;

    /** Pozdrav zavisi od doba dana. */
    public function getHeading(): string|Htmlable
    {
        $hour = now()->hour;
        $greeting = match (true) {
            $hour >= 4 && $hour < 11 => 'Dobro jutro',
            $hour >= 11 && $hour < 18 => 'Dobar dan',
            default => 'Dobra večer',
        };

        return $greeting.', '.strtok(filament()->getUserName(auth()->user()), ' ');
    }

    public function getSubheading(): string|Htmlable|null
    {
        return Shop::name().' · '.now()->format('d. m. Y.');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('orders')->label('Narudžbe')->icon('lucide-shopping-bag')->color('gray')->url(OrderResource::getUrl()),
            Action::make('product')->label('Dodaj proizvod')->icon('lucide-plus')->url(ProductResource::getUrl('create')),
        ];
    }

    public function filtersForm(Schema $schema): Schema
    {
        $custom = fn (Get $get) => $get('period') === 'datumi';

        return $schema->components([
            Grid::make(['default' => 2, 'sm' => 3, 'xl' => 5])->columnSpanFull()->schema([
                Select::make('period')->label('Razdoblje')->options(Period::OPTIONS)->default('30')->selectablePlaceholder(false)
                    ->columnSpan(['default' => 2, 'sm' => 1]),
                DatePicker::make('od')->label('Od')->maxDate(today())->visible($custom),
                DatePicker::make('do')->label('Do')->maxDate(today())->visible($custom),
            ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([...$this->beforeFilters(), $this->getFiltersFormContentComponent(), $this->getWidgetsContentComponent()]);
    }

    /**
     * Stanje dropshipping agenta. Prikazuje se samo ako trgovina ima taj modul.
     *
     * @return array<Component>
     */
    protected function beforeFilters(): array
    {
        return view()->exists('filament.dropshipping.status') ? [View::make('filament.dropshipping.status')] : [];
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
