<?php

namespace App\Models\Order;

use App\Models\OrderLine\OrderLine;
use App\Models\Shipping\Shipping;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    const PENDING = 1;
    const IN_PROGRESS = 2;
    const SENT = 3;
    const PAID = 4; // Finished: the customer has the order and the shop has the money
    const FAILED = 5; // The customer did not take the package
    const CANCELLATION_REQUESTED = 6; // The customer wants to cancel and it is not settled yet
    const CANCELED = 7; // Settled: the shop has the package and the customer has the money

    const UNSUCCESSFUL = [self::FAILED, self::CANCELED]; // Not in the value of the orders

    const DELIVERY = 'delivery';
    const PICKUP = 'pickup'; // In the shop, free. Such an order has no shipping record.

    const PICKUP_ADDRESS = 'Jovana Cvijića 39, Novi Sad'; // Keep in sync with the storefront (siteContent.ts)

    // Without the characters that are easily mixed up (0 and O, 1, I and L) and without vowels, so that no word can appear
    const NUMBER_CHARACTERS = 'BCDFGHJKMNPQRSTVWXYZ23456789';

    const NUMBER_LENGTH = 5;

    protected $attributes = ['delivery_method' => self::DELIVERY];

    protected $fillable = ['order_date', 'shipping_id', 'user_id', 'price', 'order_status_id', 'note', 'shipping_price', 'delivery_method', 'tracking_number', 'pickup_ready_at', 'pickup_ready_until', 'due_date', 'cancellation_reason', 'checkout_key'];

    protected static function booted(): void
    {
        static::creating(function (Order $order) {
            $order->order_number ??= self::newOrderNumber();
        });
    }

    /**
     * The number shown to people instead of the id, which would tell how many orders the shop has.
     * It is not a secret: it must never be enough to open an order.
     */
    public static function newOrderNumber(): string
    {
        do {
            $number = '';
            for ($i = 0; $i < self::NUMBER_LENGTH; $i++) {
                $number .= self::NUMBER_CHARACTERS[random_int(0, strlen(self::NUMBER_CHARACTERS) - 1)];
            }
            // At least one letter, so that it does not look like an id
        } while (ctype_digit($number) || self::where('order_number', $number)->exists());

        return $number;
    }

    public function isPickup(): bool
    {
        return $this->delivery_method === self::PICKUP;
    }

    public function shipping()
    {
        return $this->belongsTo(Shipping::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function order_lines()
    {
        return $this->hasMany(OrderLine::class);
    }

    public function order_status()
    {
        return $this->belongsTo(OrderStatus::class);
    }
}
