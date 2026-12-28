<?php

namespace Tests\Feature\Dropshipping;

use App\Enums\Dropshipping\DropshippingOrderStatus as State;
use App\Enums\OrderStatus;
use App\Mail\AgentAlert;
use App\Mail\OrderShipped;
use App\Models\Dropshipping\AutomationRule;
use App\Models\Dropshipping\DropshippingOrder;
use App\Models\Dropshipping\SupplierOrder;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Services\Dropshipping\Orders;
use App\Services\Dropshipping\Settings;
use App\Services\OrderService;
use App\Services\Payments;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrdersTest extends AgentTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Setting::updateOrCreate(['key' => 'order_email'], ['label' => 'E-mail', 'value' => 'trgovina@primjer.test']);
        $this->cjAnswers['/shopping/order/createOrderV2'] = ['orderId' => 'CJ-77', 'orderAmount' => '7.00'];
        $this->cjAnswers['/shopping/order/getOrderDetail'] = ['orderId' => 'CJ-77', 'orderStatus' => 'UNSHIPPED', 'orderAmount' => 7];
        $this->cjAnswers['/logistic/trackInfo'] = [['trackingNumber' => 'T1', 'trackingStatus' => 'In transit']];
    }

    private function order(array $extra = []): Order
    {
        $black = $this->published()->variants[0]->product;
        $quantities = [$black->id => 2] + $extra;

        return app(OrderService::class)->place(['name' => 'Test Kupac', 'phone' => '0911234567', 'email' => 'kupac@primjer.test', 'address' => 'Ulica 1', 'postal_code' => '10000', 'city' => 'Zagreb', 'note' => null, 'payment_method' => Payments::BANK], $quantities, (string) Str::uuid());
    }

    private function automate(): void
    {
        AutomationRule::set(AutomationRule::ORDERS, true);
        $this->cj->update(['is_approved' => true]);
    }

    private function work(): void
    {
        $this->artisan('shop:dropshipping', ['--seconds' => 30])->assertSuccessful();
    }

    private function part(): DropshippingOrder
    {
        return DropshippingOrder::with(['supplierOrder', 'order'])->sole();
    }

    private function created(): int
    {
        return $this->cjRequests('/createOrderV2');
    }

    public function test_paid_order_is_sent_once_and_followed_to_the_customer(): void
    {
        $this->automate();
        $order = $this->order();
        $this->work();
        $this->assertSame([State::AwaitingPayment, 0], [$this->part()->status, $this->created()]);

        app(Payments::class)->markPaid($order);
        $this->work();
        $this->work();
        app(Orders::class)->send($this->part()->id);

        $part = $this->part();
        $this->assertSame([1, 'CJ-77'], [$this->created(), $part->supplierOrder->supplier_order_id]);
        $this->assertSame(OrderStatus::Processing, $order->refresh()->status);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/createOrderV2') && $r['payType'] === 3 && $r['isSandbox'] === 0 && $r['logisticName'] === 'CJPacket' && $r['fromCountryCode'] === 'DE' && $r['products'][0]['vid'] === 'P1-V1' && $r['products'][0]['quantity'] === 2 && $r['shippingZip'] === '10000');

        $this->cjAnswers['/shopping/order/getOrderDetail'] = ['orderStatus' => 'SHIPPED', 'trackNumber' => 'T1', 'trackingUrl' => 'https://prati.test/T1'];
        $this->travel(2)->hours();
        $this->work();
        $this->assertSame([State::Shipped, OrderStatus::Shipped], [$this->part()->status, $order->refresh()->status]);
        $this->get("/narudzba/$order->checkout_token")->assertOk()->assertSee('T1')->assertSee('https://prati.test/T1');

        $this->cjAnswers['/logistic/trackInfo'] = [['trackingStatus' => 'Delivered']];
        $this->travel(2)->hours();
        $this->work();
        $this->assertSame([State::Delivered, OrderStatus::Delivered], [$this->part()->status, $order->refresh()->status]);
        Mail::assertSent(OrderShipped::class, 1);
    }

    public function test_manual_approval_is_the_default(): void
    {
        $order = $this->order();
        try {
            app(Orders::class)->approve($this->part(), null);
            $this->fail();
        } catch (ValidationException) {
        }
        app(Payments::class)->markPaid($order);
        $this->work();
        $this->assertSame([State::AwaitingApproval, 0], [$this->part()->status, $this->created()]);

        app(Orders::class)->approve($this->part(), null);
        $this->work();
        $this->assertSame([State::Created, 1], [$this->part()->status, $this->created()]);
    }

    public function test_unapproved_supplier_is_never_automatic(): void
    {
        $this->automate();
        $this->cj->update(['is_approved' => false]);
        app(Payments::class)->markPaid($this->order());
        $this->work();
        $this->assertSame(State::AwaitingApproval, $this->part()->status);
    }

    public function test_lost_answer_is_repeated_with_the_same_number(): void
    {
        $this->automate();
        $numbers = [];
        $this->cjAnswers['/shopping/order/createOrderV2'] = function (Request $r) use (&$numbers) {
            $numbers[] = $r['orderNumber'];

            return count($numbers) === 1 ? throw new ConnectionException('prekid') : ['orderId' => 'CJ-77'];
        };
        app(Payments::class)->markPaid($this->order());
        $this->work();
        $this->assertSame([State::Queued, null], [$this->part()->status, $this->part()->supplierOrder->supplier_order_id]);

        // Zaliha je u međuvremenu nestala, ali narudžba možda već postoji, pa se svejedno pita za nju.
        $this->cjAnswers['/product/query'] = $this->cjProduct(variant: ['inventories' => []]);
        $this->travel(5)->minutes();
        $this->work();
        $this->assertCount(2, $numbers);
        $this->assertSame($numbers[0], $numbers[1]);
        $this->assertSame('CJ-77', $this->part()->supplierOrder->supplier_order_id);
    }

    public function test_answer_without_order_id_is_not_success(): void
    {
        $this->automate();
        $this->cjAnswers['/shopping/order/createOrderV2'] = ['message' => 'ok'];
        app(Payments::class)->markPaid($this->order());
        $this->work();
        $this->assertSame([State::Queued, null], [$this->part()->status, $this->part()->supplierOrder->confirmed_at]);
    }

    public function test_rejected_order_waits_for_admin_and_can_be_retried(): void
    {
        $this->automate();
        $this->cjAnswers['/shopping/order/createOrderV2'] = $this->cjError(1603000, 'Create order fail');
        app(Payments::class)->markPaid($this->order());
        $this->work();
        $this->assertSame(State::Failed, $this->part()->status);
        $this->assertStringContainsString('Create order fail', $this->part()->problem);
        Mail::assertSent(AgentAlert::class);

        $this->cjAnswers['/shopping/order/createOrderV2'] = ['orderId' => 'CJ-78'];
        app(Orders::class)->approve($this->part(), null);
        $this->work();
        $this->assertSame('CJ-78', $this->part()->supplierOrder->supplier_order_id);
    }

    public function test_missing_stock_and_higher_cost_stop_the_order(): void
    {
        $this->automate();
        app(Payments::class)->markPaid($this->order());
        $this->cjAnswers['/product/query'] = $this->cjProduct(variant: ['variantSellPrice' => 9]);
        $this->work();
        $this->assertSame([State::Failed, 0], [$this->part()->status, $this->created()]);
        $this->assertStringContainsString('porasla', $this->part()->problem);

        $this->cjAnswers['/product/query'] = $this->cjProduct(variant: ['inventories' => [['countryCode' => 'DE', 'totalInventory' => 1]]]);
        app(Orders::class)->approve($this->part(), null);
        $this->work();
        $this->assertSame(0, $this->created());
        $this->assertStringContainsString('nema dovoljno', $this->part()->problem);
    }

    public function test_sandbox_order_does_not_touch_the_customer_and_can_be_sent_for_real(): void
    {
        Settings::save(['sandbox' => true]);
        $this->automate();
        $order = $this->order();
        app(Payments::class)->markPaid($order);
        $this->cjAnswers['/shopping/order/getOrderDetail'] = ['orderStatus' => 'SHIPPED', 'trackNumber' => 'T1'];
        $this->work();
        $this->work();
        $this->assertSame([State::Shipped, true, OrderStatus::New], [$this->part()->status, $this->part()->supplierOrder->is_sandbox, $order->refresh()->status]);
        Mail::assertNotSent(OrderShipped::class);
        $this->get("/narudzba/$order->checkout_token")->assertDontSee('T1');

        Settings::save(['sandbox' => false]);
        $this->cjAnswers['/shopping/order/getOrderDetail'] = ['orderStatus' => 'UNSHIPPED'];
        app(Orders::class)->sendForReal($this->part(), null);
        $this->work();
        $this->assertFalse($this->part()->supplierOrder->is_sandbox);
        $this->assertSame(2, $this->created());
    }

    public function test_cancelling_before_and_after_sending(): void
    {
        $order = $this->order();
        app(OrderService::class)->changeStatus($order, OrderStatus::Cancelled);
        $this->assertSame(State::Cancelled, $this->part()->status);

        app(OrderService::class)->changeStatus($order, OrderStatus::Confirmed);
        app(Payments::class)->markPaid($order);
        app(Orders::class)->approve($this->part(), null);
        $this->work();
        app(OrderService::class)->changeStatus($order->refresh(), OrderStatus::Cancelled);
        $this->assertStringContainsString('Otkaži narudžbu i kod dobavljača', $this->part()->problem);

        try {
            app(OrderService::class)->delete($order);
            $this->fail();
        } catch (ValidationException) {
            $this->assertSame(1, SupplierOrder::count());
        }
    }

    public function test_own_goods_are_not_sent_to_the_supplier_and_keep_status_manual(): void
    {
        $this->automate();
        $own = $this->product();
        $order = $this->order([$own->id => 1]);
        app(Payments::class)->markPaid($order);
        $this->work();
        $this->assertCount(1, $this->part()->lines);
        $this->assertSame([State::Created, OrderStatus::New], [$this->part()->status, $order->refresh()->status]);
    }

    public function test_sold_quantity_stays_reserved_until_the_supplier_knows(): void
    {
        $this->order();
        $this->travel(2)->hours();
        $this->work();
        $this->assertSame(8, Product::where('sku', 'CJP1-01')->value('stock'));
    }

    public function test_shop_without_agent_records_nothing(): void
    {
        $product = $this->product();
        app(OrderService::class)->place(['name' => 'K', 'phone' => '1', 'email' => null, 'address' => 'U', 'postal_code' => '10000', 'city' => 'Z'], [$product->id => 1], (string) Str::uuid());
        $this->assertSame(0, DropshippingOrder::count());
    }

    public function test_import_tax_is_prepaid_and_expensive_imports_wait_for_review(): void
    {
        $this->automate();
        $order = $this->order();
        $this->part()->update(['ship_from' => 'CN']);
        app(Payments::class)->markPaid($order);
        $this->work();
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/createOrderV2') && $r['fromCountryCode'] === 'CN' && $r['iossType'] === 3);

        $second = $this->order();
        $part = $second->dropshippingOrders()->sole();
        $part->update(['ship_from' => 'CN', 'revenue' => 200]);
        app(Payments::class)->markPaid($second);
        $this->work();
        $this->assertSame([State::Failed, 1], [$part->refresh()->status, $this->created()]);
        $this->assertStringContainsString('150 €', $part->problem);
    }
}
