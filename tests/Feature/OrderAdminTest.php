<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\StockMovement;
use App\Services\OrderService;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class OrderAdminTest extends TestCase
{
    use RefreshDatabase;

    private function order(Product $product, int $quantity = 2, array $data = []): Order
    {
        return app(OrderService::class)->place($data + [
            'name' => 'Test Kupac', 'phone' => '091 234 5678', 'email' => null, 'address' => 'Ulica 1', 'postal_code' => '10000', 'city' => 'Zagreb', 'note' => null,
        ], [$product->id => $quantity], (string) Str::uuid());
    }

    public function test_status_changes_directly_in_the_list(): void
    {
        $product = $this->product();
        $order = $this->order($product, 5);
        $this->actingAs($this->user('operater'));
        $page = Livewire::test(ListOrders::class)->assertOk();

        $page->call('updateTableColumnState', 'status', (string) $order->id, 'poslana')->assertNotified();
        $this->assertSame(OrderStatus::Shipped, $order->refresh()->status);
        $this->assertSame(auth()->id(), $order->history()->first()->user_id);

        $page->call('updateTableColumnState', 'status', (string) $order->id, 'otkazana');
        $this->assertSame(5, $product->refresh()->stock);

        $product->setStock(1, null);
        $page->call('updateTableColumnState', 'status', (string) $order->id, 'nova');
        $this->assertSame([OrderStatus::Cancelled, 1], [$order->refresh()->status, $product->refresh()->stock]);

        $page->call('updateTableColumnState', 'status', (string) $order->id, 'izmišljen');
        $this->assertSame(OrderStatus::Cancelled, $order->refresh()->status);
    }

    public function test_status_changes_for_selected_orders(): void
    {
        $orders = collect([$this->order($this->product()), $this->order($this->product())]);
        $this->actingAs($this->user('operater'));

        Livewire::test(ListOrders::class)->selectTableRecords($orders->pluck('id')->all())
            ->callAction(TestAction::make('status')->table()->bulk(), ['status' => 'poslana'])->assertHasNoFormErrors();

        $this->assertSame(2, Order::where('status', 'poslana')->count());
    }

    public function test_deleting_returns_stock_once_and_removes_customer_data(): void
    {
        $product = $this->product();
        $order = $this->order($product);
        $cancelled = $this->order($product);
        app(OrderService::class)->changeStatus($cancelled, OrderStatus::Cancelled);
        $this->actingAs($this->user('admin'));

        Livewire::test(ListOrders::class)->callAction(TestAction::make('delete')->table($cancelled))->assertNotified();
        $this->assertSame(3, $product->refresh()->stock);

        Livewire::test(ViewOrder::class, ['record' => $order->id])->callAction('delete')->assertRedirect('/admin/orders');
        $this->assertSame([5, 0], [$product->refresh()->stock, (int) $product->sold_count]);
        $this->assertSame([0, 0], [Order::count(), Customer::count()]);
        $this->assertSame(4, StockMovement::count(), 'Trag o zalihi ostaje.');
    }

    public function test_sent_orders_and_operators_cannot_delete(): void
    {
        $order = $this->order($this->product());
        $this->actingAs($this->user('operater'));
        Livewire::test(ViewOrder::class, ['record' => $order->id])->assertActionHidden('delete')->assertActionVisible('label');

        app(OrderService::class)->changeStatus($order, OrderStatus::Delivered);
        $this->expectException(ValidationException::class);
        app(OrderService::class)->delete($order);
    }

    public function test_labels(): void
    {
        Setting::addMissing();
        Setting::find('company')->update(['value' => 'Primjer d.o.o.']);
        $a = $this->order($this->product(['price' => 30]), 2, ['name' => 'Ana <b>Anić</b>', 'note' => 'Zvati poslije 16']);
        $b = $this->order($this->product(['price' => 200]), 1);
        $url = "/admin/naljepnice?narudzbe=$a->id,$b->id,abc";
        $this->get($url)->assertRedirect('/admin/login');

        $this->actingAs($this->user('operater'));
        $this->get($url)->assertOk()->assertSee('Ana <b>Anić</b>')->assertSee('66,00 €')->assertSee('200,00 €')
            ->assertSee('Zvati poslije 16')->assertSee('091 234 5678')->assertSee('Primjer d.o.o.')->assertSee('100mm 150mm');
        $this->get("$url&format=a4")->assertOk()->assertSee('size: A4', false);
        $this->get('/admin/naljepnice?narudzbe=999')->assertNotFound();
    }
}
