<?php

namespace App\Mail;

use App\Models\Order\Order;
use App\Models\Order\OrderPricing;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OrderToAdmin extends Mailable
{
    use Queueable, SerializesModels;

    public Order $order;

    public User $user;

    /**
     * Create a new message instance.
     */
    public function __construct(Order $order, User $user)
    {
        $this->order = $order;
        $this->user = $user;
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->order->isPickup() ? 'Nova porudzbina: lično preuzimanje' : 'Nova porudzbina:',
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'mail.order-to-admin',
            with: [
                'order' => $this->order,
                'user' => $this->user,
                'shippingPrice' => OrderPricing::shippingPrice($this->order),
            ]
        );
    }

    /**
     * Get the attachments for the message.
     *
     * @return array<int, \Illuminate\Mail\Mailables\Attachment>
     */
    public function attachments(): array
    {
        return [];
    }
}
