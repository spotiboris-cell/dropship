<?php

namespace App\Mail;

use App\Models\Dropshipping\SupplierOrder;
use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Kupcu, kad pošiljka dobije broj za praćenje. */
class OrderShipped extends Mailable
{
    use Queueable;

    public function __construct(public Order $order, public SupplierOrder $shipment) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Narudžba {$this->order->number} je na putu");
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.poslano');
    }
}
