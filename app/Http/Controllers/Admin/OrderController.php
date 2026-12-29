<?php

namespace App\Http\Controllers\Admin;

use App\Models\Order\Order;
use App\Models\Order\OrderPricing;
use App\Models\Order\OrderService;
use App\Models\Order\OrderStatus;
use App\Models\Stats\ShopStats;
use App\Models\Stats\VisitorEvent;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class OrderController
{
    private const DEFAULT_DAYS = 45; // With today

    protected OrderService $orderService;

    public function __construct(OrderService $orderService)
    {
        $this->orderService = $orderService;
    }

    public function index(Request $request)
    {
        return Inertia::render('Admin/Orders/Orders', $this->periodProps($request));
    }

    /**
     * The first and the last day of the shown orders, without a choice the last 45 days.
     *
     * @return array{Carbon, Carbon}
     */
    private function period(Request $request): array
    {
        $request->validate(['from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d']);
        $today = now(ShopStats::TIMEZONE)->startOfDay();
        $to = $request->filled('to') ? Carbon::parse($request->input('to'), ShopStats::TIMEZONE)->min($today) : $today->copy();
        $from = $request->filled('from') ? Carbon::parse($request->input('from'), ShopStats::TIMEZONE) : $to->copy()->subDays(self::DEFAULT_DAYS - 1);

        return [$from->min($to), $to];
    }

    private function periodProps(Request $request): array
    {
        [$from, $to] = $this->period($request);

        return ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'today' => now(ShopStats::TIMEZONE)->toDateString()];
    }

    public function show($id)
    {
        $order = $this->orderService->getOrderById($id);

        abort_unless($order, 404);
        return Inertia::render('Admin/Orders/Order', [
            'order' => $order,
            'shippingPrice' => OrderPricing::shippingPrice($order),
            'visitor' => $this->visitor($order),
            'attempts' => \App\Models\Order\OrderAttempt::where('order_id', $order->id)
                ->get(['id', 'status', 'created_at']),
        ]);
    }

    /**
     * How the customer found the shop, known only for one who agreed to be followed.
     */
    private function visitor(Order $order): ?array
    {
        $event = VisitorEvent::where('order_id', $order->id)->with('visitor')->first();

        return $event ? [
            'id' => $event->visitor_id,
            'label' => $event->visitor->label(),
            'place' => $event->place(),
            'tag' => $event->campaign,
            'since' => $event->visitor->created_at,
            'visits' => VisitorEvent::where('visitor_id', $event->visitor_id)->where('event', 'visit')->where('id', '<', $event->id)->count(),
        ] : null;
    }

    public function tableOrders(Request $request)
    {
        $request->validate(['status' => 'nullable|array', 'status.*' => 'integer|exists:order_statuses,id']);
        $statuses = match (true) {
            $request->filled('status') => array_map(intval(...), array_values($request->input('status'))),
            $request->has('status') => OrderStatus::orderBy('id')->pluck('id')->all(), // Nothing is checked: all of them
            default => [Order::PENDING, Order::IN_PROGRESS, Order::CANCELLATION_REQUESTED, Order::FAILED],
        };

        return Inertia::render('Admin/OrdersTable/TableOrders', $this->periodProps($request) + ['statuses' => $statuses]);
    }

    public function all(Request $request)
    {
        $orders = $this->orderService->getOrdersForAdmin(...$this->period($request));
        $statuses = $this->orderService->getOrderStatusesForAdmin($orders);

        $response = [
            'json' => [
                'orders' => $orders,
                'orderIds' => $orders->keys(), // JavaScript sorts the keys of an object, so the order of the rows is here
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
            'cancellation_reason' => ['exclude_unless:order_status_id,'.Order::CANCELLATION_REQUESTED, 'required', 'string', 'max:500'],
        ], [
            'cancellation_reason.required' => 'Enter the reason. If the customer gave none, write that.',
        ]);

        $order = $this->orderService->updateStatus($orderId, (int) $data['order_status_id'], $data['cancellation_reason'] ?? null);

        session()->flash('message', 'Order '.$order->order_number.' updated!');

        // The order list, the table or the order page
        return redirect()->back(fallback: route('admin.orders.show', $orderId));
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

        // The order page, or the order list with its modal
        return redirect()->back(fallback: route('admin.orders.show', $orderId));
    }

    public function updateDueDate(Request $request, $orderId)
    {
        $data = $request->validate(['due_date' => 'present|nullable|date_format:Y-m-d'], ['due_date.date_format' => 'Enter a date.']);

        $this->orderService->updateOrder($orderId, $data);

        session()->flash('message', $data['due_date'] ? 'Due date saved!' : 'Due date removed!');

        // The order page, or the order list with its modal
        return redirect()->back(fallback: route('admin.orders.show', $orderId));
    }

    public function updatePickupReady(Request $request, $orderId)
    {
        $order = Order::findOrFail($orderId);
        $saved = $order->pickup_ready_at ? Carbon::parse($order->pickup_ready_at)->format('Y-m-d\TH:i') : null;
        $rules = ['bail', 'present', 'nullable', Rule::prohibitedIf(! $order->isPickup()), 'date_format:Y-m-d\TH:i'];
        if ($request->input('pickup_ready_at') !== $saved) { // The saved time can be emailed again later
            $rules[] = 'after_or_equal:'.now('Europe/Belgrade')->toDateString();
        }
        ['pickup_ready_at' => $readyAt, 'pickup_ready_until' => $until] = $request->validate([
            'pickup_ready_at' => $rules,
            'pickup_ready_until' => ['bail', 'present', 'nullable', 'required_with:pickup_ready_at', 'date_format:H:i',
                function ($attribute, $value, $fail) use ($request) {
                    if (is_string($start = $request->input('pickup_ready_at')) && $value <= substr($start, 11)) {
                        $fail('The end must be after the start.');
                    }
                }],
        ], [
            'pickup_ready_at.date_format' => 'Enter the date and the time.',
            'pickup_ready_at.after_or_equal' => 'This date has passed.',
            'pickup_ready_at.prohibited' => 'This order is delivered, not picked up.',
            'pickup_ready_until.*' => 'Enter until when the order can be picked up.',
        ]);

        $emailed = $this->orderService->updatePickupReady($orderId,
            $readyAt ? str_replace('T', ' ', $readyAt).':00' : null, $readyAt ? $until.':00' : null);

        if ($readyAt && ! $emailed) {
            session()->flash('error', 'The time is saved, but the email was not sent. Try again.');
        } else {
            session()->flash('message', $readyAt ? 'Pickup time emailed to the customer!' : 'Pickup time removed!');
        }

        // The order page, or the order list with its modal
        return redirect()->back(fallback: route('admin.orders.show', $orderId));
    }
}
