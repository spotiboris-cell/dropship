<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Mail\NewOrder;
use App\Mail\OrderReceived;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\StockMovement;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
use Tests\TestCase;

class OrderTest extends TestCase
{
    use RefreshDatabase;

    private function form(array $data = []): array
    {
        return $data + [
            'name' => 'Test Kupac', 'phone' => '091 234 5678', 'address' => 'Ulica 1', 'postal_code' => '10000',
            'city' => 'Zagreb', 'email' => '', 'note' => '', 'token' => (string) Str::uuid(),
        ];
    }

    private function contact(): array
    {
        return collect($this->form(['email' => null, 'note' => null]))->except('token')->all();
    }

    public function test_guest_order_takes_stock_and_sends_mail(): void
    {
        Mail::fake();
        Setting::create(['key' => 'order_email', 'label' => 'E-mail', 'value' => 'trgovina@primjer.test']);
        $product = $this->product(['price' => 40, 'sale_price' => 35]);
        $this->postJson('/kosarica', ['id' => $product->id, 'quantity' => 2])->assertOk()->assertJsonPath('count', 2);

        $this->post('/narudzba', $this->form(['email' => 'kupac@primjer.test']))->assertRedirect();

        $order = Order::with('items')->sole();
        $this->assertSame(['70.00', '6.00', '76.00'], [$order->subtotal, $order->delivery_fee, $order->total]);
        $this->assertSame(3, $product->refresh()->stock);
        $this->assertSame(-2, StockMovement::sole()->change);
        $this->get("/narudzba/$order->checkout_token")->assertOk()->assertSee($order->number);
        $this->getJson('/kosarica')->assertJsonPath('count', 0);
        Mail::assertSent(NewOrder::class, 'trgovina@primjer.test');
        Mail::assertSent(OrderReceived::class, 'kupac@primjer.test');
    }

    public function test_every_shop_address_gets_its_own_mail(): void
    {
        Mail::fake();
        Setting::create(['key' => 'order_email', 'label' => 'E-mail', 'value' => 'a@primjer.test, b@primjer.test;a@primjer.test']);
        $this->postJson('/kosarica', ['id' => $this->product()->id]);

        $this->post('/narudzba', $this->form())->assertRedirect();

        Mail::assertSent(NewOrder::class, 2);
        foreach (['a@primjer.test', 'b@primjer.test'] as $email) {
            Mail::assertSent(NewOrder::class, fn ($mail) => $mail->hasTo($email) && count($mail->to) === 1);
        }
    }

    #[TestWith([UnexpectedResponseException::class, 2])]
    #[TestWith([TransportException::class, 1])]
    public function test_mail_errors_never_cancel_the_order(string $error, int $attempts): void
    {
        Setting::create(['key' => 'order_email', 'label' => 'E-mail', 'value' => 'a@primjer.test, b@primjer.test']);
        Mail::shouldReceive('to')->times($attempts)->andReturnSelf();
        Mail::shouldReceive('send')->times($attempts)->andThrow(new $error('greška', 550));
        $this->postJson('/kosarica', ['id' => $this->product()->id]);

        $this->post('/narudzba', $this->form())->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(1, Order::count());
    }

    public function test_mail_contents_render(): void
    {
        $order = app(OrderService::class)->place($this->contact(), [$this->product()->id => 1], (string) Str::uuid());

        (new NewOrder($order))->assertSeeInHtml('091 234 5678');
        (new OrderReceived($order))->assertSeeInHtml('56');
    }

    public function test_same_form_twice_makes_one_order(): void
    {
        $product = $this->product();
        $form = $this->form();
        $this->postJson('/kosarica', ['id' => $product->id]);

        $first = $this->post('/narudzba', $form);
        $this->post('/narudzba', $form)->assertRedirect($first->headers->get('Location'));

        $this->assertSame(1, Order::count());
        $this->assertSame(4, $product->refresh()->stock);
    }

    public function test_cannot_order_more_than_stock(): void
    {
        $product = $this->product(['stock' => 1]);
        $service = app(OrderService::class);
        $service->place($this->contact(), [$product->id => 1], (string) Str::uuid());

        try {
            $service->place($this->contact(), [$product->id => 1], (string) Str::uuid());
            $this->fail('Druga narudžba nije smjela proći.');
        } catch (ValidationException) {
            $this->assertSame(1, Order::count());
            $this->assertSame(0, $product->refresh()->stock);
        }
    }

    public function test_free_delivery_uses_admin_settings(): void
    {
        $product = $this->product(['price' => 80]);
        $this->postJson('/kosarica', ['id' => $product->id, 'quantity' => 2])->assertJsonPath('delivery', 'Besplatna');

        Setting::create(['key' => 'free_delivery_over', 'label' => 'x', 'value' => '500']);
        $this->getJson('/kosarica')->assertJsonPath('delivery', '6,00 €');
    }

    public function test_invalid_form_is_rejected(): void
    {
        $this->postJson('/kosarica', ['id' => $this->product()->id]);

        $this->post('/narudzba', $this->form(['name' => '', 'phone' => '12', 'postal_code' => '78']))
            ->assertSessionHasErrors(['name', 'phone', 'postal_code']);
        $this->assertSame(0, Order::count());
    }

    public function test_empty_cart_cannot_be_ordered(): void
    {
        $this->post('/narudzba', $this->form())->assertSessionHasErrors('cart');
    }

    public function test_cancelling_returns_stock_once(): void
    {
        $a = $this->product();
        $b = $this->product();
        $service = app(OrderService::class);
        $order = $service->place($this->contact(), [$a->id => 2, $b->id => 1], (string) Str::uuid());

        $service->changeStatus($order, OrderStatus::Cancelled);
        $service->changeStatus($order, OrderStatus::Returned);
        $this->assertSame([5, 5], [$a->refresh()->stock, $b->refresh()->stock]);

        $service->changeStatus($order, OrderStatus::Confirmed);
        $this->assertSame(3, $a->refresh()->stock);
        $this->assertSame(2, Product::find($a->id)->sold_count);
    }

    public function test_many_searches_do_not_block_the_order(): void
    {
        for ($i = 0; $i < 25; $i++) {
            $this->getJson('/pretraga/prijedlozi?q=abc')->assertOk();
        }
        $this->postJson('/kosarica', ['id' => $this->product()->id]);

        $this->post('/narudzba', $this->form())->assertRedirectContains('/narudzba/');
        $this->assertSame(1, Order::count());
    }

    public function test_too_many_order_attempts_get_a_clear_page(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->post('/narudzba', []);
        }

        $this->post('/narudzba', [])->assertTooManyRequests()->assertSee('Pričekaj minutu');
    }
}
