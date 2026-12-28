<?php

namespace App\Services;

use App\Mail\NewWithdrawal;
use App\Mail\WithdrawalReceived;
use App\Models\Withdrawal;
use App\Support\Shop;
use Illuminate\Contracts\Mail\Mailable;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Potvrda kupcu i obavijest trgovini. Greška pri slanju ne poništava izjavu. */
class WithdrawalMessages
{
    public function send(Withdrawal $withdrawal): void
    {
        $this->confirm($withdrawal);

        foreach (Shop::orderEmails() as $email) {
            $this->mail($email, new NewWithdrawal($withdrawal));
        }
    }

    public function confirm(Withdrawal $withdrawal): bool
    {
        if (! $this->mail($withdrawal->email, new WithdrawalReceived($withdrawal))) {
            return false;
        }

        return $withdrawal->update(['confirmed_at' => now()]);
    }

    private function mail(string $email, Mailable $message): bool
    {
        try {
            Mail::to($email)->send($message);

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }
}
