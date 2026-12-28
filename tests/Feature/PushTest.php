<?php

namespace Tests\Feature;

use App\Filament\Pages\PhoneApp;
use App\Models\Order;
use App\Models\PushDevice;
use App\Services\PushNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class PushTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = 'https://fcm.googleapis.com/fcm/send/abc';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Mail::fake();
        Http::preventStrayRequests();
    }

    private function placeOrder(): void
    {
        $this->postJson('/korpa', ['id' => $this->product()->id]);
        $this->post('/narudzba', [
            'name' => 'Test Kupac', 'phone' => '065 123 456', 'address' => 'Ulica 1', 'postal_code' => '78000', 'city' => 'Banja Luka', 'token' => (string) Str::uuid(),
        ])->assertRedirect();
    }

    public function test_phone_app_carries_the_name_of_the_shop(): void
    {
        config(['app.name' => 'Primjer']);
        $this->get('/admin.webmanifest')->assertOk()->assertHeader('Content-Type', 'application/manifest+json')->assertJson(['name' => 'Primjer administracija', 'start_url' => '/admin/orders']);
    }

    private function decode(string $text): string
    {
        return base64_decode(strtr($text, '-_', '+/'));
    }

    public function test_every_device_is_told_about_a_new_order_without_its_details(): void
    {
        Http::fake(['*/abc' => Http::response('', 201), '*/ugaseno' => Http::response('', 410), '*' => Http::response('', 500)]);
        $push = app(PushNotifier::class);
        $user = $this->user('operater');
        foreach ([self::PHONE, 'https://web.push.apple.com/ugaseno', 'https://updates.push.services.mozilla.com/greska'] as $endpoint) {
            $push->register($user, $endpoint, 'Mozilla/5.0 (Linux; Android 16) Chrome/140.0');
        }

        $this->placeOrder();

        Http::assertSentCount(3);
        Http::assertSent(function ($request) use ($push) {
            preg_match('/^vapid t=([^.]+)\.([^.]+)\.([^,]+), k=(.+)$/', $request->header('Authorization')[0], $m);
            $claims = json_decode($this->decode($m[2]), true);

            // Isti potpis provjerava i Google: javni ključ iz zaglavlja, a potpis vraćen u DER zapis.
            $der = '';
            foreach (str_split($this->decode($m[3]), 32) as $number) {
                $number = ltrim($number, "\0");
                $number = ord($number[0]) > 127 ? "\0$number" : $number;
                $der .= "\x02".chr(strlen($number)).$number;
            }
            $public = "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode(hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200').$this->decode($m[4])), 64)."-----END PUBLIC KEY-----\n";

            return $request->body() === '' && $m[4] === $push->publicKey() && $claims['aud'] === 'https://'.parse_url($request->url(), PHP_URL_HOST)
                && openssl_verify("$m[1].$m[2]", "\x30".chr(strlen($der)).$der, $public, OPENSSL_ALGO_SHA256) === 1;
        });
        $this->assertSame(2, PushDevice::count(), 'Ugašen uređaj se briše, a onaj s prolaznom greškom ostaje.');
    }

    public function test_orders_work_when_notifications_fail(): void
    {
        RefreshDatabaseState::$migrated = false;
        Schema::drop('push_devices');
        $this->placeOrder();
        $this->assertSame(1, Order::count());

        $this->actingAs($this->user('admin'));
        $this->get('/admin/aplikacija')->assertRedirect('/admin');
    }

    public function test_notification_text_needs_login_and_hides_the_customer(): void
    {
        $this->getJson('/admin/zadnja-narudzba')->assertUnauthorized();
        $this->placeOrder();
        $order = Order::sole();

        $this->actingAs($this->user('operater'));
        $this->getJson('/admin/zadnja-narudzba')->assertOk()->assertDontSee('Kupac')->assertJson([
            'title' => "Nova narudžba $order->number", 'body' => '62,00 KM, Banja Luka. Ukupno novih: 1', 'url' => "/admin/orders/$order->id",
        ]);
    }

    public function test_device_is_turned_on_tested_and_removed(): void
    {
        Http::fake(['*' => Http::response('', 201)]);
        $other = app(PushNotifier::class)->register($this->user('admin'), self::PHONE.'2', '');
        $this->actingAs($this->user('operater'));
        $this->get('/admin/aplikacija')->assertOk()->assertSee('admin.webmanifest');

        $page = Livewire::test(PhoneApp::class)->call('enable', self::PHONE)->call('enable', self::PHONE)->call('test')->assertNotified('Probno obavještenje je poslano.');
        Http::assertSentCount(1);
        $this->getJson('/admin/zadnja-narudzba')->assertJsonPath('title', 'Obavještenja rade');

        $page->call('remove', $other->id)->call('remove', PushDevice::firstWhere('user_id', auth()->id())->id);
        $this->assertSame([$other->id], PushDevice::pluck('id')->all());
    }

    #[TestWith(['http://fcm.googleapis.com/x'])]
    #[TestWith(['https://127.0.0.1/x'])]
    #[TestWith(['https://fcm.googleapis.com.zlo.ba/x'])]
    #[TestWith(['https://zlofcm.googleapis.com.ba'])]
    #[TestWith(['nije adresa'])]
    public function test_unknown_push_services_are_refused(string $endpoint): void
    {
        $this->actingAs($this->user('admin'));
        Livewire::test(PhoneApp::class)->call('enable', $endpoint);
        $this->assertSame(0, PushDevice::count());
    }
}
