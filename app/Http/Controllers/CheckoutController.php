<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\Cart;
use App\Services\Dropshipping\Module;
use App\Services\OrderMessages;
use App\Services\OrderService;
use App\Services\Payments;
use App\Services\PushNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CheckoutController extends Controller
{
    public function show(Cart $cart)
    {
        return view('checkout', ['cart' => $cart->summary(), 'token' => (string) Str::uuid(), 'methods' => Payments::methods($cart->lines()->pluck('product.id')->all())]);
    }

    public function store(Request $request, Cart $cart, OrderService $orders, Payments $payments)
    {
        $lines = $cart->lines();
        $methods = Payments::methods($lines->pluck('product.id')->all());
        // Kad je samo jedan način, kupac ga ne bira.
        $request->mergeIfMissing(['payment_method' => count($methods) === 1 ? array_key_first($methods) : null]);

        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'phone' => ['required', 'string', 'max:40', 'regex:/^[\d\s+\/\-()]+$/', function ($attribute, $value, $fail) {
                if (strlen(preg_replace('/\D/', '', $value)) < 8) {
                    $fail('Upiši broj telefona, kurir te zove prije dostave.');
                }
            }],
            'address' => ['required', 'string', 'min:3', 'max:200'],
            'postal_code' => ['required', 'digits:5'],
            'city' => ['required', 'string', 'min:2', 'max:100'],
            'email' => ['nullable', 'email', 'max:190'],
            'note' => ['nullable', 'string', 'max:500'],
            'token' => ['required', 'uuid'],
            'payment_method' => [Rule::excludeIf($lines->isEmpty()), 'required', Rule::in(array_keys($methods))],
        ], [
            'payment_method.*' => $methods === [] ? 'Ove proizvode trenutno nije moguće platiti. Nazovi nas.' : 'Izaberi način plaćanja.',
            'name.*' => 'Upiši ime i prezime.',
            'phone.*' => 'Upiši broj telefona, kurir te zove prije dostave.',
            'address.*' => 'Upiši ulicu i broj.',
            'postal_code.*' => 'Poštanski broj ima 5 cifara.',
            'city.*' => 'Upiši mjesto.',
            'email.*' => 'E-mail adresa nije ispravna.',
            'note.*' => 'Napomena može imati najviše 500 znakova.',
        ]);

        $token = $data['token'];
        unset($data['token']);

        // Dvostruki klik: narudžba već postoji, pokaži istu potvrdu.
        $order = Order::where('checkout_token', $token)->first()
            ?? $orders->place($data, $lines->mapWithKeys(fn ($l) => [$l['product']->id => $l['quantity']])->all(), $token);

        if ($order->wasRecentlyCreated) {
            $cart->clear();
            // Kod kartice se potvrda šalje tek kad plaćanje uspije.
            if ($order->payment_method !== Payments::CARD) {
                app(OrderMessages::class)->send($order);
            }
            // Poslije odgovora kupcu, da ne čeka. Greška se samo zapiše.
            defer(fn () => rescue(fn () => app(PushNotifier::class)->send()));
        }

        if ($order->payment_method === Payments::CARD && $order->awaitsPayment() && $url = $payments->start($order)) {
            return redirect()->away($url);
        }

        return redirect()->route('checkout.done', $order->checkout_token);
    }

    public function done(string $token, Payments $payments)
    {
        $order = Order::where('checkout_token', $token)->with('items.product.mainImage')->firstOrFail();

        // Kupac se često vrati prije nego što Stripe pošalje svoju poruku.
        if ($order->payment_method === Payments::CARD && $order->awaitsPayment()) {
            rescue(fn () => $payments->check($order));
            $order->refresh();
        }

        return view('done', ['order' => $order, 'shipments' => Module::isReady() ? $order->dropshippingOrders()->with('supplierOrder')->get()->pluck('supplierOrder')->filter(fn ($shipment) => $shipment?->tracking_number && ! $shipment->is_sandbox) : collect()]);
    }

    /** Ponovni pokušaj plaćanja iste narudžbe. */
    public function pay(string $token, Payments $payments)
    {
        $order = Order::where('checkout_token', $token)->firstOrFail();
        $url = $order->payment_method === Payments::CARD && $order->awaitsPayment() ? $payments->start($order) : null;

        return $url ? redirect()->away($url) : redirect()->route('checkout.done', $token);
    }
}
