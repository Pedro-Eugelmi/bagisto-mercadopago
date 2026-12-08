<?php

namespace BagistoMercadoPagoPix\Mail;

use BagistoMercadoPagoPix\Models\Charge;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Webkul\Shop\Mail\Mailable;

class PixCodeNotification extends Mailable
{
    /**
     * Create a new message instance.
     */
    public function __construct(public Charge $charge) {}

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        $order = $this->charge->order;

        return new Envelope(
            to: [new Address($order->customer_email, $order->customer_full_name)],
            subject: trans('mercadopago_pix::app.emails.pix-subject', ['id' => $order->increment_id]),
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(view: 'mercadopago_pix::emails.pix-code');
    }
}
