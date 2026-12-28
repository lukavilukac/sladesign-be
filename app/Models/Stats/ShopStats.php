<?php

namespace App\Models\Stats;

use App\Models\Product\Product;
use Illuminate\Support\Facades\DB;

/**
 * Anonymous daily totals of what happens in the shop. Orders are not counted here, they are read from the orders table.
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
    ];

    private const COLUMNS = ['day', 'event', 'source', 'campaign', 'ad', 'detail', 'device', 'product_id'];

    // Anyone can put any text in a link, so there is a limit on how many campaigns and sites one day remembers.
    private const MAX_VISIT_ROWS = 500;

    private const BOTS = '/bot|crawl|spider|slurp|preview|externalhit|headless|lighthouse|pagespeed|monitor/i';

    /**
     * Counts one event, or ignores it when it is not valid.
     */
    public function count(array $data, string $userAgent): void
    {
        $event = $this->text($data, 'event');
        if (! isset(self::EVENTS[$event]) || $userAgent === '' || preg_match(self::BOTS, $userAgent)) {
            return;
        }

        $row = array_fill_keys(self::COLUMNS, '');
        $row['day'] = now(self::TIMEZONE)->toDateString();
        $row['event'] = $event;
        $row['product_id'] = 0;

        if ($event === 'visit') {
            [$row['source'], $row['detail']] = VisitSource::find($this->text($data, 'utm_source'), $this->text($data, 'utm_medium'),
                $this->text($data, 'utm_content'), mb_strtolower($this->text($data, 'referrer')), $userAgent);
            $row['campaign'] = $this->text($data, 'utm_campaign');
            $row['ad'] = str_ends_with($row['source'], '_ad') ? $this->text($data, 'utm_content') : '';
            $row['device'] = preg_match('/Mobi|Android|iPhone|iPad/i', $userAgent) ? 'phone' : 'computer';
            if ($row['campaign'].$row['ad'].$row['detail'] !== '' && $this->isFull($row)) {
                $row['campaign'] = $row['ad'] = $row['detail'] = '';
            }
        } elseif (self::EVENTS[$event] !== []) {
            $row['detail'] = $this->text($data, 'detail');
            if (! in_array($row['detail'], self::EVENTS[$event], true)) {
                return;
            }
        }

        if (in_array($event, ['view_product', 'add_to_cart'])) {
            $row['product_id'] = filter_var($data['product_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
            if (! Product::whereKey($row['product_id'])->exists()) {
                return;
            }
        }

        DB::transaction(fn () => DB::table('shop_stats')->upsert([$row + ['total' => 1]], self::COLUMNS,
            ['total' => DB::raw('shop_stats.total + 1')]), 3);
    }

    private function isFull(array $row): bool
    {
        return ! DB::table('shop_stats')->where($row)->exists()
            && DB::table('shop_stats')->where('day', $row['day'])->where('event', 'visit')->count() >= self::MAX_VISIT_ROWS;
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
