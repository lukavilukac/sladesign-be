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
    const DONE = 4;
    const FAILED = 5;

    const DELIVERY = 'delivery';
    const PICKUP = 'pickup'; // In the shop, free. Such an order has no shipping record.

    const PICKUP_ADDRESS = 'Jovana Cvijića 39, Novi Sad'; // Keep in sync with the storefront (siteContent.ts)

    protected $attributes = ['delivery_method' => self::DELIVERY];

    protected $fillable = ['order_date', 'shipping_id', 'user_id', 'price', 'order_status_id', 'note', 'shipping_price', 'delivery_method', 'tracking_number', 'pickup_ready_at'];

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
