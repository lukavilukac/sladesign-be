<?php

namespace App\Http\Controllers\Admin;

use App\Models\Order\Order;
use App\Models\Order\OrderAttempt;
use App\Services\OrderAudit;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Spatie\Activitylog\Models\Activity;

class OrderHistoryController
{
    /** Steps of every successful order. They stay in the database, the admin sees only "Order saved". */
    private const CREATION_STEPS = ['request_received', 'validation_passed', 'customer_prepared', 'shipping_prepared',
        'order.created', 'orderline.created', 'orderlinemodifier.created'];

    public function attempts(Request $request)
    {
        $filters = $request->validate([
            'status' => 'nullable|in:received,processing,validation_failed,failed,created,created_with_mail_errors,duplicate',
            'checkout_id' => 'nullable|uuid',
        ]);
        $attempts = OrderAttempt::query()->select(['id', 'checkout_id', 'order_id', 'status', 'created_at'])
            ->with('order:id,order_number')
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['checkout_id'] ?? null, fn ($query, $id) => $query->where('checkout_id', $id))
            ->latest()->orderByDesc('id')->paginate(25)->withQueryString();

        return Inertia::render('Admin/Orders/Attempts', ['attempts' => $attempts, 'filters' => $filters]);
    }

    public function attempt(OrderAttempt $attempt)
    {
        return Inertia::render('Admin/Orders/Attempt', ['attempt' => $attempt->load('order:id,order_number')]);
    }

    public function orderHistory(Request $request, Order $order)
    {
        $query = Activity::where('log_name', 'orders')->where(function ($query) use ($order) {
            $query->where('order_id', $order->id)->orWhereIn('attempt_id',
                OrderAttempt::where('order_id', $order->id)->select('id'));
        });

        return $this->history($request, $query);
    }

    public function attemptHistory(Request $request, OrderAttempt $attempt)
    {
        return $this->history($request, Activity::where('log_name', 'orders')->where('attempt_id', $attempt->id));
    }

    private function history(Request $request, $query)
    {
        $filters = $request->validate(['type' => 'nullable|in:all,errors,changes']);
        // Without an attempt, an item was added to an order that already existed: that is a real change.
        $query->where('event', '!=', 'change_requested') // The change itself or its failure follows.
            ->whereNot(fn ($query) => $query->whereNotNull('attempt_id')->whereIn('event', self::CREATION_STEPS))
            ->whereNot(fn ($query) => $query->whereIn('event', ['mail_sending', 'mail_sent'])
                ->where('properties->recipient_type', 'admin'));
        if (($filters['type'] ?? null) === 'errors') {
            $query->whereIn('event', ['creation_failed', 'validation_failed', 'request_failed', 'mail_failed', 'change_failed']);
        } elseif (($filters['type'] ?? null) === 'changes') {
            $query->where('event', 'like', '%.%');
        }

        return $query->orderByDesc('id')->paginate(25)->through(function ($entry) {
            $identifier = $entry->properties['request_id'] ?? $entry->attempt_id;

            return [
                'id' => $entry->id, 'event' => $entry->event, 'created_at' => $entry->created_at,
                'properties' => $entry->properties, 'changes' => $entry->attribute_changes,
                'attempt_id' => $entry->attempt_id,
                'log_url' => $identifier ? OrderAudit::viewerUrl($identifier) : null,
            ];
        });
    }
}
