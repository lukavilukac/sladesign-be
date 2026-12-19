<?php

namespace App\Mail;

use App\Models\Order\Order;
use App\Models\Order\OrderPricing;
use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class OrderShipped extends Mailable
{
    // The page cannot open a given shipment from a link, so the mail also explains how to enter the number.
    const TRACKING_PAGE = 'https://www.posta.rs/lat/alati/pracenje-posiljke.aspx';

    public function __construct(public Order $order, public User $user) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Porudžbina je poslata: SlaDesign');
    }

    public function content(): Content
    {
        $address = $this->order->shipping ?? $this->user; // Old orders have no shipping record

        return new Content(view: 'mail.order-shipped', with: [
            'address' => implode(', ', array_filter([
                $address->address, $address->apartment, trim($address->postal_code.' '.$address->city),
            ])),
            'shippingPrice' => OrderPricing::shippingPrice($this->order),
        ]);
    }
}
