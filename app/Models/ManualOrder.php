<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** An order that the admin sets with numbers, in the column named by the model's ORDER_COLUMN. */
trait ManualOrder
{
    /** The lowest number first, then the ones without a number. The last changed is first among equals. */
    public function scopeInManualOrder(Builder $query): void
    {
        $query->orderByRaw('`'.self::ORDER_COLUMN.'` is null')
            ->orderBy(self::ORDER_COLUMN)
            ->orderByDesc('updated_at')
            ->orderByDesc('id');
    }

    /** @param array<int, int|null> $orders The number for each id; null removes it. */
    public static function saveManualOrder(array $orders): void
    {
        // A new number is not a change of the record, or it would move the ones without a number.
        self::withoutTimestamps(fn () => DB::transaction(function () use ($orders) {
            foreach ($orders as $id => $order) {
                self::whereKey($id)->update([self::ORDER_COLUMN => $order]);
            }
        }));
    }
}
