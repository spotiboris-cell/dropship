<?php

namespace App\Services;

use App\Mail\NewOrder;
use App\Mail\OrderReceived;
use App\Models\Order;
use App\Support\Shop;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
use Throwable;

/** Potvrda kupcu i obavijest trgovini o novoj narudžbi. */
class OrderMessages
{
    /** Greška pri slanju e-maila ne smije poništiti narudžbu. */
    public function send(Order $order): void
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
