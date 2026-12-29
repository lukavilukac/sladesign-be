<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Requests\CreateOrderRequest;
use App\Models\Order\Order;
use App\Models\Order\OrderService;
use App\Models\Stats\ShopStats;
use Illuminate\Http\Request;

class OrderController
{
    private OrderService $orderService;

    public function __construct(OrderService $orderService)
    {
        $this->orderService = $orderService;
    }

    /**
     * @throws \Exception
     */
    public function create(CreateOrderRequest $request, ShopStats $stats)
    {
        $data = $request->validated();
        $data['order_status_id'] = Order::PENDING;

        $order = $this->orderService->createOrder($data);

        // The link that brought the customer is not validated and not a part of the order, so it can neither refuse an order nor be saved with it.
        // The same goes for the ID of a visitor who agreed to be followed. The shop leaves both out in a browser whose owner turned counting off.
        if ($order->wasRecentlyCreated && is_array($link = $request->input('link'))) {
            $stats->countOrder($order, $link, (string) $request->userAgent(), $request->input('visitor'));
        }

        return response()->json(['order_number' => $order->order_number], $order->wasRecentlyCreated ? 201 : 200);
    }

    public function update($id, Request $request)
    {

    }
}
