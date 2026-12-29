<?php

namespace App\Models\Stats;

use App\Models\Order\Order;
use App\Models\Product\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Anonymous daily totals of what happens in the shop. The orders themselves are read from the orders table:
 * here is only how many of them, and of what value, each link brought. The same events of a visitor who agreed to it
 * also go to the history of that visitor.
 */
class ShopStats
{
    const TIMEZONE = 'Europe/Belgrade';

    /** The events the storefront may send, with the details each of them may have. */
    const EVENTS = [
        'visit' => [],
        'view_product' => [],
        'add_to_cart' => ['card', 'product'],
        'view_cart' => ['header', 'product', 'checkout'],
        'begin_checkout' => [],
        'checkout_error' => ['network', 'server', 'too_many', 'unavailable', 'invalid'],
        'link_consent' => ['yes', 'no'], // The answer of a visitor who was asked whether the shop may remember the link
    ];

    /** Counted by the API when an order is saved, so the storefront must not send them. */
    const ORDER = 'order';

    const ORDERED_PRODUCT = 'ordered_product'; // The total is the number of pieces

    private const COLUMNS = ['day', 'event', 'source', 'campaign', 'ad', 'detail', 'device', 'product_id'];

    // Anyone can put any text in a link, so there is a limit on how many campaigns and sites one day remembers for each event.
    private const MAX_ROWS = 500;

    private const BOTS = '/bot|crawl|spider|slurp|preview|externalhit|headless|lighthouse|pagespeed|monitor/i';

    public function __construct(private VisitorHistory $visitors) {}

    /**
     * Counts one event, or ignores it when it is not valid.
     */
    public function count(array $data, string $userAgent): void
    {
        $this->safely(function () use ($data, $userAgent) {
            $event = $this->text($data, 'event');
            if (! isset(self::EVENTS[$event]) || $userAgent === '' || preg_match(self::BOTS, $userAgent)) {
                return;
            }

            $row = ['event' => $event];
            if ($event === 'visit') {
                $row = $this->visit($data, $userAgent);
                $row['device'] = preg_match('/Mobi|Android|iPhone|iPad/i', $userAgent) ? 'phone' : 'computer';
            } elseif (self::EVENTS[$event] !== []) {
                $row['detail'] = $this->text($data, 'detail');
                if (! in_array($row['detail'], self::EVENTS[$event], true)) {
                    return;
                }
            }

            if (in_array($event, ['add_to_cart', 'begin_checkout'])) {
                $row += $this->link($data, $userAgent);
            }
            if (in_array($event, ['view_product', 'add_to_cart'])) {
                $row['product_id'] = filter_var($data['product_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
                if (! Product::whereKey($row['product_id'])->exists()) {
                    return;
                }
            }

            $this->add($row);
            if ($event !== 'link_consent') {
                $this->remember($data, $row);
            } elseif ($row['detail'] === 'yes' && ! $this->visitors->knows($data['visitor'] ?? null)) {
                // The visit began before the answer, so it comes with it, and so does the product that is open.
                $this->remember($data, $this->visit($data, $userAgent));
                $product = filter_var($data['product_id'] ?? null, FILTER_VALIDATE_INT);
                if ($product && Product::whereKey($product)->exists()) {
                    $this->remember($data, ['event' => 'view_product', 'product_id' => $product]);
                }
            }
        });
    }

    /**
     * Adds a new order to the totals of the link that brought the customer. The order itself does not remember the link,
     * but the history of a visitor who agreed to it remembers both.
     */
    public function countOrder(Order $order, array $link, string $userAgent, mixed $visitor = null): void
    {
        $this->safely(function () use ($order, $link, $userAgent, $visitor) {
            $row = $this->link($link, $userAgent);
            if ($order->user->is_admin) {
                return;
            }
            $this->remember(['visitor' => $visitor], ['event' => self::ORDER, 'order_id' => $order->id] + $row);
            if ($row['source'] === '') {
                return;
            }
            $this->add(['event' => self::ORDER] + $row, amount: (float) $order->price);
            foreach ($order->order_lines->groupBy('product_id') as $productId => $lines) {
                $this->add(['event' => self::ORDERED_PRODUCT, 'product_id' => $productId] + $row, (int) $lines->sum('quantity'));
            }
        });
    }

    private function remember(array $data, array $event): void
    {
        if (Str::isUuid($uuid = $data['visitor'] ?? null)) {
            $this->visitors->record($uuid, $event);
        }
    }

    private function visit(array $data, string $userAgent): array
    {
        [$source, $detail] = VisitSource::find($this->text($data, 'utm_source'), $this->text($data, 'utm_medium'),
            $this->text($data, 'utm_content'), mb_strtolower($this->text($data, 'referrer')), $userAgent);

        return $this->named(['event' => 'visit', 'source' => $source, 'detail' => $detail], $data);
    }

    /**
     * After the first page only the parameters of the link and the app are known, so the source is often empty.
     */
    private function link(array $data, string $userAgent): array
    {
        [$source] = VisitSource::find($this->text($data, 'utm_source'), $this->text($data, 'utm_medium'), $this->text($data, 'utm_content'), '', $userAgent);
        $row = $this->named(['source' => $source], $data);

        return $source === 'direct' && $row['campaign'] === '' ? array_fill_keys(array_keys($row), '') : $row;
    }

    private function named(array $row, array $data): array
    {
        $row['campaign'] = $this->text($data, 'utm_campaign');
        $row['ad'] = str_ends_with($row['source'], '_ad') ? $this->text($data, 'utm_content') : '';

        return $row;
    }

    private function add(array $row, int $total = 1, float $amount = 0): void
    {
        $row += ['day' => now(self::TIMEZONE)->toDateString(), 'product_id' => 0] + array_fill_keys(self::COLUMNS, '');
        // The details of a visit are the name of a site. For the other events they come from the list above.
        $free = $row['event'] === 'visit' ? ['campaign', 'ad', 'detail'] : ['campaign', 'ad'];
        if (implode('', array_intersect_key($row, array_flip($free))) !== '' && $this->isFull($row)) {
            $row = array_fill_keys($free, '') + $row;
        }

        $amount = number_format($amount, 2, '.', '');
        DB::transaction(fn () => DB::table('shop_stats')->upsert([$row + ['total' => $total, 'amount' => $amount]], self::COLUMNS,
            ['total' => DB::raw("shop_stats.total + $total"), 'amount' => DB::raw("shop_stats.amount + $amount")]), 3);
    }

    private function isFull(array $row): bool
    {
        return ! DB::table('shop_stats')->where($row)->exists()
            && DB::table('shop_stats')->where('day', $row['day'])->where('event', $row['event'])->count() >= self::MAX_ROWS;
    }

    /**
     * The shop must work also when counting does not. Only logged: an error email for every visitor would be worse than a missing number.
     * Without the message, because the one from the database contains the ID of the visitor.
     */
    private function safely(callable $count): void
    {
        try {
            $count();
        } catch (Throwable $exception) {
            Log::warning('A shop event was not counted', ['exception' => $exception::class, 'code' => $exception->getCode()]);
        }
    }

    /**
     * A name or an ID. Anything else is left out, above all an email address that ended up in a link.
     */
    private function text(array $data, string $key): string
    {
        $value = $data[$key] ?? '';

        return is_string($value) && preg_match('/^[\pL\pN _.|:+\-]{1,100}$/u', $value = trim($value)) ? $value : '';
    }
}
