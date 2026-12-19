<?php

namespace App\Http\Controllers\Admin;

use App\Models\Order\Order;
use App\Models\Order\OrderPricing;
use App\Models\Order\OrderService;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class OrderController
{
    protected OrderService $orderService;

    public function __construct(OrderService $orderService)
    {
        $this->orderService = $orderService;
    }

    public function index()
    {
        return Inertia::render('Admin/Orders/Orders');
    }

    public function show($id)
    {
        $order = $this->orderService->getOrderById($id);

        abort_unless($order, 404);
        return Inertia::render('Admin/Orders/Order', [
            'order' => $order,
            'shippingPrice' => OrderPricing::shippingPrice($order),
            'attempts' => \App\Models\Order\OrderAttempt::where('order_id', $order->id)
                ->get(['id', 'status', 'created_at']),
        ]);
    }

    public function tableOrders()
    {
        return Inertia::render('Admin/OrdersTable/TableOrders');
    }

    public function all()
    {
        $orders = $this->orderService->getAllOrdersForAdmin();
        $statuses = $this->orderService->getAllOrderStatusesForAdmin();

        $response = [
            'json' => [
                'orders' => $orders,
                'columns' => $statuses,
                'columnOrder' => $statuses->pluck('id')->values()
            ]
        ];


        return response()->json($response);
    }

    public function updateStatus(Request $request, $orderId)
    {
        $data = $request->validate([
            'order_status_id' => 'required|integer|exists:order_statuses,id',
            'redirectRoute' => 'nullable'
        ]);

        $this->orderService->updateOrder($orderId, Arr::only($data, ['order_status_id']));

        session()->flash('message', 'Order ' . $orderId . ' updated!');

        $redirectUrl = data_get($data, 'redirectRoute', 'admin.orders.index');

        return to_route($redirectUrl);
    }

    public function updateTrackingNumber(Request $request, $orderId)
    {
        if (is_string($number = $request->input('tracking_number'))) {
            // Receipts and websites show the number with spaces or dashes.
            $request->merge(['tracking_number' => strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $number)) ?: $number]);
        }
        $number = $request->validate([
            'tracking_number' => [
                'present', 'nullable', Rule::prohibitedIf(Order::findOrFail($orderId)->isPickup()),
                'regex:/^[A-Z]{2}\d{9}RS$/',
            ],
        ], [
            'tracking_number.regex' => 'Enter the 13 characters from the receipt, for example PE123456789RS.',
            'tracking_number.prohibited' => 'This order is picked up in the shop.',
        ])['tracking_number'];

        $emailed = $this->orderService->updateTrackingNumber($orderId, $number);

        if ($number && ! $emailed) {
            session()->flash('error', 'The number is saved, but the email was not sent. Try again.');
        } else {
            session()->flash('message', $number ? 'Tracking number emailed to the customer!' : 'Tracking number removed!');
        }

        return to_route('admin.orders.show', $orderId);
    }
}
