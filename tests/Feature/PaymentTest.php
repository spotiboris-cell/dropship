<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Mail\OrderReceived;
use App\Models\Order;
use App\Models\Page;
use App\Models\Setting;
use App\Services\Dropshipping\Scheduler;
use App\Support\PageText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class PaymentTest extends TestCase
{
    use RefreshDatabase;

    private array $session = ['id' => 'cs_1', 'url' => 'https://checkout.stripe.com/c/1', 'status' => 'open', 'payment_status' => 'unpaid'];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['shop.currency' => 'EUR', 'shop.country' => 'HR', 'shop.stripe.secret' => 'sk_test', 'shop.stripe.webhook_secret' => 'whsec']);
        foreach (['bank_iban' => 'HR1210010051863000160', 'bank_recipient' => 'Tvrtka d.o.o.'] as $key => $value) {
            Setting::updateOrCreate(['key' => $key], ['label' => $key, 'value' => $value]);
        }
        Http::preventStrayRequests();
        Http::fake(['api.stripe.com/*' => fn () => Http::response($this->session)]);
    }

    private function buy(string $method): Order
    {
        $this->postJson('/kosarica', ['id' => $this->product()->id])->assertOk();
        $this->post('/narudzba', ['name' => 'Test Kupac', 'phone' => '091 123 4567', 'address' => 'Ulica 1', 'postal_code' => '10000', 'city' => 'Zagreb', 'email' => 'kupac@primjer.test', 'token' => (string) Str::uuid(), 'payment_method' => $method])->assertRedirect();

        return Order::latest('id')->first();
    }

    private function webhook(array $session, ?string $secret = 'whsec', ?int $time = null)
    {
        $body = json_encode(['type' => 'checkout.session.completed', 'data' => ['object' => $session]]);
        $time ??= time();

        return $this->call('POST', '/poruke/stripe', [], [], [], ['HTTP_STRIPE_SIGNATURE' => "t=$time,v1=".hash_hmac('sha256', "$time.$body", $secret), 'CONTENT_TYPE' => 'application/json'], $body);
    }

    private function paid(Order $order, array $data = []): array
    {
        return $data + ['id' => 'cs_1', 'payment_status' => 'paid', 'amount_total' => (int) round($order->total * 100), 'currency' => 'eur', 'metadata' => ['order_id' => (string) $order->id]];
    }

    public function test_card_order_is_paid_once_through_signed_message(): void
    {
        $this->get('/narudzba')->assertOk();
        $order = $this->buy('kartica');
        Http::assertSent(fn (Request $r) => $r['line_items[0][price_data][unit_amount]'] === (int) round($order->total * 100) && $r['line_items[0][price_data][currency]'] === 'eur');
        Mail::assertNothingSent();

        $this->webhook($this->paid($order), 'lažno')->assertStatus(400);
        $this->webhook($this->paid($order), time: time() - 900)->assertStatus(400);
        $this->webhook($this->paid($order, ['amount_total' => 1]))->assertOk();
        $this->assertNull($order->refresh()->paid_at);

        $this->webhook($this->paid($order))->assertOk();
        $this->webhook($this->paid($order))->assertOk();
        $this->assertNotNull($order->refresh()->paid_at);
        Mail::assertSent(OrderReceived::class, 1);
        $this->get("/narudzba/$order->checkout_token")->assertSee('je plaćena');
    }

    public function test_customer_can_retry_and_return_before_the_message(): void
    {
        $order = $this->buy('kartica');
        $this->get("/narudzba/$order->checkout_token")->assertOk()->assertSee('Plati karticom');
        $this->post("/narudzba/$order->checkout_token/plati")->assertRedirect('https://checkout.stripe.com/c/1');
        Http::assertSentCount(3);

        $this->session = $this->paid($order);
        $this->get("/narudzba/$order->checkout_token")->assertSee('je plaćena');
    }

    public function test_bank_transfer_shows_account_and_admin_confirms(): void
    {
        $order = $this->buy('racun');
        $this->get("/narudzba/$order->checkout_token")->assertOk()->assertSee('HR1210010051863000160')->assertSee($order->number);
        $this->assertTrue($order->awaitsPayment());
        Mail::assertSent(OrderReceived::class, 1);
    }

    public function test_abandoned_card_order_returns_the_stock(): void
    {
        $order = $this->buy('kartica');
        $product = $order->items()->first()->product;
        $this->travel(25)->hours();
        app(Scheduler::class)->tick();
        $this->assertSame(OrderStatus::Cancelled, $order->refresh()->status);
        $this->assertSame(5, $product->refresh()->stock);
    }

    public function test_unavailable_method_is_refused(): void
    {
        config(['shop.stripe.secret' => null]);
        $this->postJson('/kosarica', ['id' => $this->product()->id]);
        $this->post('/narudzba', ['name' => 'Test Kupac', 'phone' => '091 123 4567', 'address' => 'Ulica 1', 'postal_code' => '10000', 'city' => 'Zagreb', 'token' => (string) Str::uuid(), 'payment_method' => 'kartica'])->assertSessionHasErrors('payment_method');
        $this->assertSame(0, Order::count());
    }

    public function test_terms_describe_only_the_available_payment_methods(): void
    {
        $page = new Page(['body' => PageText::prepared('uvjeti-kupnje')]);
        $html = PageText::html($page);
        $this->assertStringContainsString('Karticom plaćaš na zaštićenoj stranici', $html);
        $this->assertStringContainsString('uplate na račun', $html);
        $this->assertStringNotContainsString('{', $html);

        config(['shop.stripe.secret' => null]);
        Setting::where('key', 'bank_iban')->first()->update(['value' => null]);
        $this->assertStringContainsString('Kartice i plaćanje unaprijed ne primamo', PageText::html($page));
    }
}
