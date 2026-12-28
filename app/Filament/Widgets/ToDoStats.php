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

    protected ?string $heading = 'Čeka na tebe';

    protected int|array|null $columns = ['default' => 2, 'xl' => 4];

    protected function getStats(): array
    {
        $products = fn (string $filter) => ProductResource::getUrl('index', ['filters' => [$filter => ['isActive' => true]]]);
        $orders = fn (OrderStatus $status) => OrderResource::getUrl('index', ['filters' => ['status' => ['values' => [$status->value]]]]);

        return [
            Stat::make('Nove narudžbe', Order::where('status', OrderStatus::New)->count())->description('Treba potvrditi')->url($orders(OrderStatus::New)),
            Stat::make('Potvrđene narudžbe', Order::where('status', OrderStatus::Confirmed)->count())->description('Treba spakovati')->url($orders(OrderStatus::Confirmed)),
            Stat::make('Nema na zalihi', Product::active()->where('stock', 0)->count())->description('Kupci ih ne mogu naručiti')->url($products('no_stock')),
            Stat::make('Bez cijene', Product::where('price', '<=', 0)->count())->description('Skriveni u trgovini')->url($products('no_price')),
        ];
    }
}
