<?php

namespace App\Filament\Widgets;

use App\Enums\OrderStatus;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Products\ProductResource;
use App\Models\Order;
use App\Models\Product;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Trenutno stanje, ne zavisi od izabranog perioda. */
class ToDoStats extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected ?string $heading = 'Trenutno stanje';

    protected int|array|null $columns = ['default' => 2, 'md' => 3, '2xl' => 6];

    protected function getStats(): array
    {
        $products = fn (string $filter) => ProductResource::getUrl('index', ['filters' => [$filter => ['isActive' => true]]]);
        $orders = fn (OrderStatus $status) => OrderResource::getUrl('index', ['filters' => ['status' => ['values' => [$status->value]]]]);

        return [
            Stat::make('Nove narudžbe', Order::where('status', OrderStatus::New)->count())->description('Treba potvrditi')->icon('lucide-bell')->url($orders(OrderStatus::New)),
            Stat::make('Potvrđene narudžbe', Order::where('status', OrderStatus::Confirmed)->count())->description('Treba zapakirati')->icon('lucide-package-check')->url($orders(OrderStatus::Confirmed)),
            Stat::make('Svi proizvodi', Product::count())->description('U katalogu')->icon('lucide-package')->url(ProductResource::getUrl()),
            Stat::make('Aktivni proizvodi', Product::active()->count())->description('Vide ih kupci')->icon('lucide-store')->url(ProductResource::getUrl('index', ['tab' => 'aktivni'])),
            Stat::make('Nema na zalihi', Product::active()->where('stock', 0)->count())->description('Ne mogu se naručiti')->icon('lucide-package-x')->url($products('no_stock')),
            Stat::make('Bez cijene', Product::where('price', '<=', 0)->count())->description('Skriveni u trgovini')->icon('lucide-badge-percent')->url($products('no_price')),
        ];
    }
}
