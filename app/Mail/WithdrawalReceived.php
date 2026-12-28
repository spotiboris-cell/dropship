<?php

namespace App\Mail;

use App\Models\Withdrawal;
use App\Support\Shop;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class WithdrawalReceived extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Withdrawal $withdrawal) {}

    public function envelope(): Envelope
    {
        return new Envelope(replyTo: array_filter([Shop::email()]), subject: 'Primili smo tvoj raskid ugovora');
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.raskid');
    }
}
