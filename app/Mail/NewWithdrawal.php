<?php

namespace App\Mail;

use App\Models\Withdrawal;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class NewWithdrawal extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Withdrawal $withdrawal) {}

    public function envelope(): Envelope
    {
        return new Envelope(replyTo: [$this->withdrawal->email], subject: "Raskid ugovora: {$this->withdrawal->order_number}");
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.raskid-novi');
    }
}
