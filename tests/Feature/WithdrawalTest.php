<?php

namespace Tests\Feature;

use App\Filament\Resources\Withdrawals\Pages\ManageWithdrawals;
use App\Mail\NewWithdrawal;
use App\Mail\WithdrawalReceived;
use App\Models\Setting;
use App\Models\Withdrawal;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class WithdrawalTest extends TestCase
{
    use RefreshDatabase;

    private function form(array $data = []): array
    {
        return $data + ['name' => 'Ana Anić', 'order_number' => '1001', 'email' => 'ana@primjer.test', 'iban' => '', 'items' => '', 'token' => (string) Str::uuid()];
    }

    public function test_customer_withdraws_and_both_sides_get_a_mail(): void
    {
        Mail::fake();
        Setting::create(['key' => 'order_email', 'label' => 'E-mail', 'value' => 'trgovina@primjer.test']);
        $order = app(OrderService::class)->place(['name' => 'Ana Anić', 'phone' => '0912345678', 'email' => null, 'address' => 'Ulica 1', 'postal_code' => '10000', 'city' => 'Zagreb', 'note' => null], [$this->product()->id => 1], (string) Str::uuid());

        $this->get('/')->assertSee(route('withdrawal'));
        $this->get("/narudzba/$order->checkout_token")->assertSee("/raskid-ugovora?narudzba=$order->number", false);
        $this->get("/raskid-ugovora?narudzba=$order->number")->assertOk()->assertSee('value="'.$order->number.'"', false)->assertSee('Potvrdi raskid ugovora');

        $form = $this->form(['order_number' => "#$order->number"]);
        $response = $this->post('/raskid-ugovora', $form)->assertRedirect();
        $this->post('/raskid-ugovora', $form)->assertRedirect($response->headers->get('Location'));

        $withdrawal = Withdrawal::sole();
        $this->assertSame($order->id, $withdrawal->order_id);
        $this->assertNotNull($withdrawal->confirmed_at);
        $this->get($response->headers->get('Location'))->assertOk()->assertSee('ana@primjer.test')->assertSee($withdrawal->created_at->format('d. m. Y. H:i:s'));
        Mail::assertSent(WithdrawalReceived::class, 1);
        Mail::assertSent(NewWithdrawal::class, 'trgovina@primjer.test');
    }

    public function test_mail_carries_the_statement_and_the_time(): void
    {
        $withdrawal = Withdrawal::create($this->form(['name' => '[klik](https://zlo.test)', 'items' => "Lampa\n\n# <b>Naslov</b>"]));
        $mail = new WithdrawalReceived($withdrawal);

        $mail->assertSeeInHtml($withdrawal->created_at->format('d. m. Y. H:i:s'));
        $mail->assertSeeInHtml('Lampa # &lt;b&gt;Naslov', false);
        $mail->assertDontSeeInHtml('href="https://zlo.test"', false);
        (new NewWithdrawal($withdrawal))->assertSeeInHtml('/admin/raskidi');
    }

    public function test_statement_is_kept_when_the_number_is_unknown_and_mail_fails(): void
    {
        Mail::shouldReceive('to')->andReturnSelf();
        Mail::shouldReceive('send')->andThrow(new TransportException('greška'));

        $response = $this->post('/raskid-ugovora', $this->form(['order_number' => 'lampa, 20. 12.']))->assertRedirect();

        $this->assertNull(Withdrawal::sole()->order_id);
        $this->assertNull(Withdrawal::sole()->confirmed_at);
        $this->get($response->headers->get('Location'))->assertSee('nismo uspjeli poslati');
    }

    public function test_invalid_form_is_rejected(): void
    {
        $this->post('/raskid-ugovora', $this->form(['name' => '', 'order_number' => '', 'email' => 'x', 'iban' => '123']))
            ->assertSessionHasErrors(['name', 'order_number', 'email', 'iban']);
        $this->get('/raskid-ugovora?narudzba[]=1')->assertOk();
        $this->assertSame(0, Withdrawal::count());
    }

    public function test_operator_resolves_and_only_admin_deletes(): void
    {
        Mail::fake();
        $withdrawal = Withdrawal::create($this->form());
        $this->get('/admin/raskidi')->assertRedirect('/admin/login');

        $this->actingAs($this->user('operater'))->get('/admin/raskidi')->assertOk()->assertSee('Ana Anić')->assertSee('Potvrda nije poslana');
        Livewire::test(ManageWithdrawals::class)
            ->callTableAction('confirm', $withdrawal)
            ->callTableAction('resolve', $withdrawal)
            ->assertTableActionHidden('delete', $withdrawal);
        $this->assertNotNull($withdrawal->refresh()->confirmed_at);
        $this->assertNotNull($withdrawal->resolved_at);

        $this->actingAs($this->user('admin'));
        Livewire::test(ManageWithdrawals::class)->callTableAction('delete', $withdrawal);
        $this->assertSame(0, Withdrawal::count());
    }
}
