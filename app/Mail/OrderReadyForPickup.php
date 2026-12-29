<?php

namespace App\Mail;

use App\Models\Order\Order;
use App\Models\Order\OrderPricing;
use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Carbon;

class OrderReadyForPickup extends Mailable
{
    public function __construct(public Order $order, public User $user) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Preuzimanje porudžbine: SlaDesign');
    }

    public function content(): Content
    {
        return new Content(view: 'mail.order-ready-for-pickup', with: [
            // Already local time, so it is only formatted and never converted.
            'readyAt' => Carbon::parse($this->order->pickup_ready_at)->locale('sr_Latn')->isoFormat('dddd, D.M.YYYY. [od] HH:mm')
                .' do '.substr($this->order->pickup_ready_until, 0, 5),
            'shippingPrice' => OrderPricing::shippingPrice($this->order),
        ]);
    }
}
