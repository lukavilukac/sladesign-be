<?php

namespace App\Models\Order;

use App\Models\Modifier\Modifier;
use App\Models\Product\Product;

/**
 * Prices orders from the catalog. Prices sent by the storefront are never trusted.
 */
class OrderPricing
{
    const SHIPPING_PRICE = 550;

    const FREE_SHIPPING_FROM = 6000;

    /**
     * Replaces the price of each line (unit price including modifiers) and of the order (subtotal without shipping).
     */
    public function apply(array $data): array
    {
        $products = Product::findMany(array_column($data['order_lines'], 'product_id'))->keyBy('id');
        $modifiers = Modifier::findMany(collect($data['order_lines'])->pluck('modifier_ids')->flatten()->filter())->keyBy('id');
        $subtotal = 0;

        foreach ($data['order_lines'] as $index => $line) {
            // Sum in hundredths so that float rounding cannot change a total.
            $unitPrice = $this->toCents($products[$line['product_id']]->price);
            foreach ($line['modifier_ids'] ?? [] as $modifierId) {
                $unitPrice += $this->toCents($modifiers[$modifierId]->price);
            }
            $data['order_lines'][$index]['price'] = $unitPrice / 100;
            $subtotal += $unitPrice * (int) $line['quantity'];
        }
        $data['price'] = $subtotal / 100;

        return $data;
    }

    /**
     * Keep in sync with the storefront (CartContext.jsx and countries.jsx).
     */
    public static function currentShippingPrice(?string $country, float|int|string $price): int
    {
        $isSerbia = in_array($country, ['Serbia', 'Srbija'], true);

        return $isSerbia && $price >= self::FREE_SHIPPING_FROM ? 0 : self::SHIPPING_PRICE;
    }

    /**
     * Saved with the order, so that a later change of the delivery price does not change old orders.
     */
    public static function shippingPrice(Order $order): int
    {
        if ($order->isPickup()) {
            return 0;
        }

        return $order->shipping_price ?? self::currentShippingPrice($order->shipping?->country, $order->price);
    }

    /**
     * The same notation as on the storefront: 1.500 RSD.
     */
    public static function format(float|int|string $price): string
    {
        $price = round((float) $price, 2);

        return number_format($price, floor($price) === $price ? 0 : 2, ',', '.').' RSD';
    }

    private function toCents(mixed $price): int
    {
        return (int) round((float) $price * 100);
    }
}
