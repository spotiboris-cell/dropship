<?php

namespace App\Services;

use App\Models\Dropshipping\SupplierProductVariant;
use App\Models\Order;
use App\Models\Setting;
use App\Services\Dropshipping\Module;
use App\Services\Dropshipping\Notifier;
use App\Services\Dropshipping\Orders;
use App\Support\Shop;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Načini plaćanja. Broj kartice nikad ne dolazi na ovaj server: kupac ga upisuje na Stripeovoj stranici.
 * https://docs.stripe.com/api/checkout/sessions
 */
class Payments
{
    public const CASH = 'pouzece';

    public const BANK = 'racun';

    public const CARD = 'kartica';

    public const LABELS = [self::CASH => 'Pouzećem, plaćaš kuriru', self::BANK => 'Uplatom na račun', self::CARD => 'Karticom'];

    /**
     * Dobavljač šalje robu direktno kupcu i ne naplaćuje je, pa se njegovi proizvodi plaćaju unaprijed.
     *
     * @param  int[]  $productIds
     * @return array<string, string>
     */
    public static function methods(array $productIds = []): array
    {
        $isReady = Module::isReady();
        $isPrepaid = $isReady && $productIds !== [] && SupplierProductVariant::whereIn('product_id', $productIds)->exists();

        return array_filter(self::LABELS, fn (string $method) => match ($method) {
            self::CASH => ! $isPrepaid && Setting::get('cash_on_delivery', 'da') !== 'ne',
            self::BANK => $isReady && filled(Setting::get('bank_iban')) && filled(Setting::get('bank_recipient')),
            self::CARD => $isReady && filled(config('shop.stripe.secret')),
        }, ARRAY_FILTER_USE_KEY);
    }

    /** Za tekstove u trgovini: „plaćaš kuriru“ vrijedi samo dok je pouzeće jedini način. */
    public static function isCashOnly(): bool
    {
        return array_keys(self::methods()) === [self::CASH];
    }

    /**
     * Rečenica za kupca, npr. „karticom ili uplatom na račun“.
     *
     * @param  int[]  $productIds
     */
    public static function text(array $productIds = []): string
    {
        $names = array_map(fn (string $method) => [self::CASH => 'pouzećem', self::BANK => 'uplatom na račun', self::CARD => 'karticom'][$method], array_keys(self::methods($productIds)));

        return implode(' ili ', array_filter([implode(', ', array_slice($names, 0, -1)), (string) end($names)]));
    }

    /** Pravi Stripeovu stranicu za plaćanje. Null kad Stripe ne odgovara: narudžba ostaje, a kupac može pokušati ponovo. */
    public function start(Order $order): ?string
    {
        try {
            // Otvorena stranica se koristi ponovo, da kupac ne može platiti istu narudžbu dva puta.
            if ($order->payment_reference) {
                $session = $this->session($order->payment_reference);
                if (($session['payment_status'] ?? '') === 'paid') {
                    $this->confirm($order, $session);

                    return null;
                }
                if (($session['status'] ?? '') === 'open' && filled($session['url'] ?? null)) {
                    return $session['url'];
                }
            }

            $session = $this->http()->withHeaders(['Idempotency-Key' => "narudzba-$order->id-".sha1((string) $order->payment_reference)])->post($this->url('/checkout/sessions'), array_filter([
                'mode' => 'payment',
                'client_reference_id' => (string) $order->id,
                'metadata[order_id]' => (string) $order->id,
                'payment_intent_data[metadata][order_id]' => (string) $order->id,
                'customer_email' => $order->email,
                'line_items[0][quantity]' => 1,
                'line_items[0][price_data][currency]' => strtolower(config('shop.currency')),
                'line_items[0][price_data][unit_amount]' => self::cents($order),
                'line_items[0][price_data][product_data][name]' => "Narudžba $order->number, ".Shop::name(),
                'locale' => 'auto',
                'expires_at' => now()->addHours(2)->timestamp,
                'success_url' => route('checkout.done', $order->checkout_token),
                'cancel_url' => route('checkout.done', $order->checkout_token),
            ], fn ($value) => $value !== null))->throw()->json();

            $order->update(['payment_reference' => $session['id']]);

            return $session['url'] ?? null;
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    public function check(Order $order): void
    {
        if ($order->payment_reference) {
            $this->confirm($order, $this->session($order->payment_reference));
        }
    }

    /** @return bool da li je poruka stvarno od Stripea */
    public function webhook(Request $request): bool
    {
        if (! self::isSigned($request->getContent(), (string) $request->header('Stripe-Signature'))) {
            return false;
        }

        $session = (array) $request->json('data.object', []);
        if (in_array($request->json('type'), ['checkout.session.completed', 'checkout.session.async_payment_succeeded'], true)) {
            $order = Order::find((int) ($session['metadata']['order_id'] ?? 0));
            $order ? $this->confirm($order, $session) : Log::warning('Stripe: plaćena je nepoznata narudžba.', ['session' => $session['id'] ?? null]);
        }

        return true;
    }

    /** Upisuje uplatu samo jednom, pa je ponovljena poruka bezopasna. */
    public function markPaid(Order $order, ?int $userId = null, ?string $method = null): bool
    {
        $isMarked = DB::transaction(function () use ($order, $method) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($locked->paid_at !== null) {
                return false;
            }

            return $locked->update(['paid_at' => now(), 'payment_method' => $method ?? $locked->payment_method]);
        });
        $order->refresh();

        if (! $isMarked) {
            return false;
        }

        if ($order->status->releasesStock()) {
            Notifier::admin("Plaćena je otkazana narudžba $order->number", 'Kupac je platio narudžbu koja je u međuvremenu otkazana. Vrati novac ili je ponovo aktiviraj.');

            return true;
        }

        if ($order->payment_method === self::CARD && $userId === null) {
            app(OrderMessages::class)->send($order);
        }

        // Dijelovi za dobavljača su do sada čekali uplatu.
        rescue(function () use ($order) {
            app(Orders::class)->register($order);
            $order->dropshippingOrders()->get()->each(fn ($part) => app(Orders::class)->advance($part));
        });

        return true;
    }

    private function confirm(Order $order, array $session): void
    {
        if (($session['payment_status'] ?? '') !== 'paid' || (string) ($session['metadata']['order_id'] ?? '') !== (string) $order->id) {
            return;
        }

        if ((int) ($session['amount_total'] ?? 0) !== self::cents($order) || strtolower((string) ($session['currency'] ?? '')) !== strtolower(config('shop.currency'))) {
            Notifier::admin("Provjeri uplatu za narudžbu $order->number", 'Iznos koji je Stripe naplatio ne odgovara iznosu narudžbe, pa nije označena kao plaćena.');

            return;
        }

        $this->markPaid($order, method: self::CARD);
    }

    private static function isSigned(string $body, string $header): bool
    {
        $secret = (string) config('shop.stripe.webhook_secret');
        if ($secret === '' || ! preg_match('/(?:^|,)t=(\d+)/', $header, $time) || abs(time() - (int) $time[1]) > 300) {
            return false;
        }

        preg_match_all('/(?:^|,)v1=([a-f0-9]{64})/', $header, $signatures);
        $expected = hash_hmac('sha256', "$time[1].$body", $secret);

        return collect($signatures[1])->contains(fn (string $signature) => hash_equals($expected, $signature));
    }

    private static function cents(Order $order): int
    {
        return (int) round((float) $order->total * 100);
    }

    private function session(string $id): array
    {
        return $this->http()->get($this->url('/checkout/sessions/'.rawurlencode($id)))->throw()->json() ?? throw new RuntimeException('Stripe je vratio prazan odgovor.');
    }

    private function http(): PendingRequest
    {
        return Http::asForm()->acceptJson()->withToken((string) config('shop.stripe.secret'))->connectTimeout(8)->timeout(20);
    }

    private function url(string $path): string
    {
        return config('shop.stripe.url').$path;
    }
}
