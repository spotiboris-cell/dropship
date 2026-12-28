<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Poruka administratoru od Dropshipping Agenta. */
class AgentAlert extends Mailable
{
    use Queueable;

    public function __construct(public string $title, public string $text) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->title);
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.agent');
    }
}
