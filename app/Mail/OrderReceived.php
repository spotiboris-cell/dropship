<?php

namespace App\Mail;

use App\Models\Order;
use App\Models\Page;
use App\Support\Shop;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OrderReceived extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Order $order) {}

    public function envelope(): Envelope
    {
        return new Envelope(replyTo: array_filter([Shop::email()]), subject: "Primili smo tvoju narudžbu {$this->order->number}");
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.potvrda', with: ['pages' => Page::where('is_published', true)->where('slug', 'uslovi-kupovine')->get()]);
    }
}
