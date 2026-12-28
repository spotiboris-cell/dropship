<?php

namespace App\Services\Dropshipping;

use App\Mail\AgentAlert;
use App\Services\PushNotifier;
use App\Support\Shop;
use Illuminate\Support\Facades\Mail;

/** Javlja administratoru da nešto treba njegovu pažnju. Neuspjelo javljanje nikad ne zaustavlja posao. */
class Notifier
{
    public static function admin(string $title, string $text): void
    {
        foreach (Shop::orderEmails() as $email) {
            rescue(fn () => Mail::to($email)->send(new AgentAlert($title, $text)));
        }

        rescue(fn () => app(PushNotifier::class)->send());
    }
}
