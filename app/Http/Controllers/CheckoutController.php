<?php

namespace App\Http\Controllers;

use App\Mail\NewOrder;
use App\Mail\OrderReceived;
use App\Models\Order;
use App\Services\Cart;
use App\Services\OrderService;
use App\Services\PushNotifier;
use App\Support\Shop;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
use Throwable;

class CheckoutController extends Controller
{
    public function show(Cart $cart)
    {
        return view('checkout', ['cart' => $cart->summary(), 'token' => (string) Str::uuid()]);
    }

    public function store(Request $request, Cart $cart, OrderService $orders)
    {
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
        ], [
            'name.*' => 'Upiši ime i prezime.',
            'phone.*' => 'Upiši broj telefona, kurir te zove prije dostave.',
            'address.*' => 'Upiši ulicu i broj.',
            'postal_code.*' => 'Poštanski broj ima 5 znamenki.',
            'city.*' => 'Upiši mjesto.',
            'email.*' => 'E-mail adresa nije ispravna.',
            'note.*' => 'Napomena može imati najviše 500 znakova.',
        ]);

        $token = $data['token'];
        unset($data['token']);

        // Dvostruki klik: narudžba već postoji, pokaži istu potvrdu.
        $order = Order::where('checkout_token', $token)->first()
            ?? $orders->place($data, $cart->lines()->mapWithKeys(fn ($l) => [$l['product']->id => $l['quantity']])->all(), $token);

        if ($order->wasRecentlyCreated) {
            $cart->clear();
            $this->notify($order);
            // Poslije odgovora kupcu, da ne čeka. Greška se samo zapiše.
            defer(fn () => rescue(fn () => app(PushNotifier::class)->send()));
        }

        return redirect()->route('checkout.done', $order->checkout_token);
    }

    public function done(string $token)
    {
        return view('done', ['order' => Order::where('checkout_token', $token)->with('items.product.mainImage')->firstOrFail()]);
    }

    /** Greška pri slanju e-maila ne smije poništiti narudžbu. */
    private function notify(Order $order): void
    {
        $messages = array_map(fn (string $email) => [$email, new NewOrder($order)], Shop::orderEmails());

        if ($order->email) {
            $messages[] = [$order->email, new OrderReceived($order)];
        }

        // Svaka poruka ide posebno, da jedna neispravna adresa ne zaustavi ostale.
        foreach ($messages as [$email, $message]) {
            try {
                Mail::to($email)->send($message);
            } catch (Throwable $e) {
                report($e);

                // Kad server za poštu uopšte nije dostupan, kupac ne čeka na svaku adresu posebno.
                if ($e instanceof TransportExceptionInterface && ! $e instanceof UnexpectedResponseException) {
                    break;
                }
            }
        }
    }
}
