<?php

namespace App\Models\Order;

use App\Mail\OrderConfirmation;
use App\Mail\OrderReadyForPickup;
use App\Mail\OrderShipped;
use App\Mail\OrderToAdmin;
use App\Models\Shipping\Shipping;
use App\Models\User;
use App\Services\OrderAudit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class OrderService
{
    public function getOrdersForAdmin(Carbon $from, Carbon $to)
    {
        return Order::whereBetween('order_date', [$from->copy()->startOfDay()->utc(), $to->copy()->endOfDay()->utc()])
            ->orderByRaw('due_date is null')->orderBy('due_date')->orderBy('order_date')->orderBy('id') // Without a due date last
            ->with('order_lines.product.product_image', 'order_lines.modifiers', 'user', 'shipping')->get()
            ->mapWithKeys(function ($order) {
                return [$order->id => $order];
            });
    }

    public function getOrderStatusesForAdmin(Collection $orders)
    {
        $orderStatuses = OrderStatus::query()
            ->orderByRaw('id = ?', [Order::FAILED])->orderBy('id')->get() // The columns of the board, Failed is the last
            ->mapWithKeys(function ($orderStatus) {
                return [$orderStatus->id => $orderStatus];
            });
        $orderStatuses->map(function ($status) use ($orders) {// frontend requres like this
            $status->orderIds = $orders->where('order_status_id', $status->id)->pluck('id')->map(function ($id) {
                return (string) $id;
            })->values();
        });

        return $orderStatuses;
    }

    public function getOrderById($id)
    {
        return Order::query()->where('id', $id)
            ->with('order_lines.product.product_image', 'order_lines.modifiers', 'user', 'shipping')
            ->first();
    }

    /**
     * An order that was already saved is returned instead of being made again; wasRecentlyCreated is false then.
     */
    public function createOrder(array $data): Order
    {
        $checkoutKey = $this->checkoutKey($data);
        $audit = app(OrderAudit::class);
        $previousAttempt = $audit->attempt;
        $attempt = $audit->attempt ?? $audit->begin($data, 'service');
        $phase = 'validation_complete';
        $completed = [];

        try {
            $attempt->update(['validated_payload' => $audit->payload($data), 'status' => 'processing']);
            $audit->record('validation_passed');
            if ($order = $this->findRepeated($checkoutKey)) {
                return $this->repeated($order, $attempt);
            }
            try {
                $order = DB::transaction(function () use ($data, $checkoutKey, $attempt, $audit, &$phase, &$completed) {
                    $phase = 'customer';
                    $phoneNumber = $data['country_code'].$data['phone_number'];
                    $pickup = ($data['delivery_method'] ?? null) === Order::PICKUP;
                    $user = $pickup
                        ? $this->upsertPickupUser($data['email_address'], $data['first_name'], $data['last_name'], $data['country_name'], $phoneNumber)
                        : $this->upsertUser($data['email_address'], $data['first_name'], $data['last_name'],
                            $data['country_name'], $data['city'], $data['address'], $phoneNumber, $data['apartment']);
                    $completed[] = $phase;
                    $audit->record('customer_prepared', properties: ['customer_id' => $user->id]);

                    $shipping = null;
                    if (! $pickup) {
                        $phase = 'shipping';
                        $shipping = $this->upsertShipping($data['country_name'], $data['city'], $data['address'], $phoneNumber, $data['apartment'], $data['postal_code'] ?? null);
                        $completed[] = $phase;
                        $audit->record('shipping_prepared', properties: ['shipping' => $shipping->getAttributes()]);
                    }

                    $phase = 'order';
                    $data = app(OrderPricing::class)->apply($data);
                    $order = Order::create([
                        'user_id' => $user->id, 'order_date' => now(),
                        'order_status_id' => $data['order_status_id'] ?? Order::PENDING,
                        'price' => $data['price'], 'shipping_id' => $shipping?->id,
                        'checkout_key' => $checkoutKey,
                        'delivery_method' => $pickup ? Order::PICKUP : Order::DELIVERY,
                        'shipping_price' => $pickup ? 0 : OrderPricing::currentShippingPrice($shipping->country, $data['price']),
                    ] + array_filter(['note' => $data['note'] ?? null]));
                    $attempt->update(['order_id' => $order->id]);
                    $completed[] = $phase;

                    foreach ($data['order_lines'] as $index => $line) {
                        $phase = 'order_line.'.$index;
                        $orderLine = $order->order_lines()->create([
                            'product_id' => $line['product_id'], 'quantity' => $line['quantity'], 'price' => $line['price'],
                        ]);
                        $completed[] = $phase;
                        $phase = 'modifiers.'.$index;
                        $orderLine->modifiers()->attach($line['modifier_ids'] ?? []);
                        $completed[] = $phase;
                    }
                    $phase = 'commit';
                    $attempt->update(['status' => 'created']);
                    // Written in the transaction: this event exists only if the order commits.
                    $audit->record('order_committed', $order, ['completed_steps' => $completed]);

                    return $order;
                });
            } catch (Throwable $exception) {
                // DB::transaction has already rolled back all business and model-audit writes.
                // The same order may have been saved by a request that was running at the same time.
                if ($exception instanceof UniqueConstraintViolationException && $order = $this->findRepeated($checkoutKey)) {
                    return $this->repeated($order, $attempt->refresh());
                }
                $attempt->refresh()->update(['status' => 'failed', 'order_id' => null]);
                $audit->record('creation_failed', properties: [
                    'phase' => $phase, 'exception' => $exception::class,
                    'message' => mb_substr($exception->getMessage(), 0, 4000),
                    'rolled_back_steps' => $completed,
                ]);
                throw $exception;
            }

            // Outside the creation catch: mail failures cannot roll back or invalidate the order.
            // If a caller owns an outer transaction, wait for its actual commit as well.
            DB::afterCommit(function () use ($order, $attempt, $audit) {
                $previous = $audit->attempt;
                $audit->attempt = $attempt;
                try {
                    $user = $order->user;
                    $this->sendOrderMail($order, new OrderToAdmin($order, $user), config('mail.admin_address'), 'admin');
                    $this->sendOrderMail($order, new OrderConfirmation($order, $user), $user->email, 'customer');
                } finally {
                    $audit->attempt = $previous;
                }
            });

            return $order;
        } finally {
            $audit->attempt = $previousAttempt;
        }
    }

    /**
     * The shop sends the same checkout_id until the order succeeds. The content is a part of the key,
     * because a customer who changed something before trying again must not be left with the old order.
     */
    private function checkoutKey(array $data): ?string
    {
        return isset($data['checkout_id']) ? hash('sha256', serialize($data)) : null;
    }

    private function findRepeated(?string $checkoutKey): ?Order
    {
        return $checkoutKey ? Order::where('checkout_key', $checkoutKey)->first() : null;
    }

    private function repeated(Order $order, OrderAttempt $attempt): Order
    {
        $attempt->update(['status' => 'duplicate', 'order_id' => $order->id]);
        app(OrderAudit::class)->record('duplicate_order_returned', $order);

        return $order;
    }

    private function sendOrderMail(Order $order, Mailable $mail, ?string $recipient, string $kind): bool
    {
        $audit = app(OrderAudit::class);
        $about = ['recipient_type' => $kind, 'mail' => class_basename($mail)];
        $sent = false;
        try {
            $audit->record('mail_sending', $order, $about, system: true);
            try {
                if ($recipient === null || trim($recipient) === '') {
                    throw new \RuntimeException('Order notification recipient is not configured.');
                }
                Mail::to($recipient)->send($mail);
                $sent = true;
            } catch (Throwable $exception) {
                $audit->attempt?->update(['status' => 'created_with_mail_errors']);
                $audit->failure('mail_failed', $exception, $kind.'_mail', $order, $about);
                Log::error('Order notification failed', [
                    'order_id' => $order->id, 'attempt_id' => $audit->attempt?->id,
                    'phase' => $kind.'_mail', 'exception' => $exception,
                ]);

                return false;
            }
            $audit->record('mail_sent', $order, $about, system: true);
        } catch (Throwable $exception) {
            // Even an audit failure after commit must not turn a saved order into an HTTP 500.
            report($exception);
        }

        return $sent;
    }

    /**
     * @return User
     */
    public function upsertUser(string $email, string $firstName, string $lastName, string $country, string $city, string $address, string $phoneNumber, ?string $apartment): Model
    {
        return User::query()->updateOrCreate([
            'email' => $email,
        ],
            [
                'first_name' => $firstName,
                'last_name' => $lastName,
                'country' => $country,
                'city' => $city,
                'address' => $address,
                'phone_number' => $phoneNumber,
                'apartment' => (string) $apartment,
            ]
        );
    }

    /**
     * The address is not asked for, so the one from an earlier delivery stays as it was.
     */
    private function upsertPickupUser(string $email, string $firstName, string $lastName, string $country, string $phoneNumber): User
    {
        $user = User::query()->firstOrNew(['email' => $email], ['country' => $country, 'city' => '', 'address' => '', 'apartment' => '']);
        $user->fill(['first_name' => $firstName, 'last_name' => $lastName, 'phone_number' => $phoneNumber])->save();

        return $user;
    }

    public function upsertShipping(string $country, string $city, string $address, string $phoneNumber, ?string $apartment, ?string $postalCode = null): Model
    {
        return Shipping::query()->firstOrCreate([
            'postal_code' => $postalCode,
            'country' => $country,
            'city' => $city,
            'address' => $address,
            'phone_number' => $phoneNumber,
            'apartment' => (string) $apartment,
        ]);
    }

    public function updateOrder($id, $data)
    {
        return DB::transaction(function () use ($id, $data) {
            $order = Order::lockForUpdate()->findOrFail($id);
            $order->update($data);

            return $order;
        });
    }

    /**
     * The reason stays with a canceled order. When an order goes on, the reason is only in its history.
     */
    public function updateStatus($id, int $statusId, ?string $cancellationReason = null): Order
    {
        return $this->updateOrder($id, ['order_status_id' => $statusId] + match ($statusId) {
            Order::CANCELLATION_REQUESTED => ['cancellation_reason' => $cancellationReason],
            Order::CANCELED => [],
            default => ['cancellation_reason' => null],
        });
    }

    /**
     * Saves the number and, unless it was removed, emails it to the customer.
     *
     * @return bool whether the email was sent
     */
    public function updateTrackingNumber($id, ?string $trackingNumber): bool
    {
        $order = DB::transaction(function () use ($id, $trackingNumber) {
            $order = Order::lockForUpdate()->findOrFail($id);
            $order->tracking_number = $trackingNumber;
            if ($trackingNumber && in_array($order->order_status_id, [Order::PENDING, Order::IN_PROGRESS])) {
                $order->order_status_id = Order::SENT;
            }
            $order->save();

            return $order;
        });

        return $trackingNumber && $this->sendOrderMail($order, new OrderShipped($order, $order->user), $order->user->email, 'customer');
    }

    /**
     * Saves when the order can be picked up and, unless it was removed, emails it to the customer.
     *
     * @return bool whether the email was sent
     */
    public function updatePickupReady($id, ?string $readyAt, ?string $until): bool
    {
        $order = $this->updateOrder($id, ['pickup_ready_at' => $readyAt, 'pickup_ready_until' => $until]);

        return $readyAt && $this->sendOrderMail($order, new OrderReadyForPickup($order, $order->user), $order->user->email, 'customer');
    }

    public function deleteOrder($id)
    {
        DB::transaction(function () use ($id) {
            Order::lockForUpdate()->findOrFail($id)->delete();
        });
    }
}
