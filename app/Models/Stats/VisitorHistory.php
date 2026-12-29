<?php

namespace App\Models\Stats;

use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * What the visitors who agreed to it did in the shop. When one of them takes the consent back, and in any case after a year,
 * the history is deleted and only its numbers are added to the totals of a month. The terms of use of the shop promise this.
 */
class VisitorHistory
{
    const MONTHS = 12;

    private const LINK = ['month', 'source', 'campaign'];

    private const NUMBERS = ['visitors', 'visits', 'added', 'ordered', 'days_to_order'];

    // Anyone can send events, so there is a limit on what they can fill the database with.
    private const MAX_EVENTS = 1000;

    private const MAX_NEW_A_DAY = 2000;

    public function record(string $uuid, array $event): void
    {
        $uuid = strtolower($uuid);
        $visitor = Visitor::where('uuid', $uuid)->first();
        // Not only by the answer: that request may have been lost, or counting may have been turned off at the time.
        if (! $visitor && in_array($event['event'], ['visit', ShopStats::ORDER])
            && Visitor::where('created_at', '>=', now()->subDay())->count() < self::MAX_NEW_A_DAY) {
            $visitor = Visitor::firstOrCreate(['uuid' => $uuid]);
        }
        if ($visitor && ($event['event'] === ShopStats::ORDER || $visitor->events()->count() < self::MAX_EVENTS)) {
            $visitor->events()->create(Arr::except($event, 'device'));
        }
    }

    public function knows(mixed $uuid): bool
    {
        return is_string($uuid) && Visitor::where('uuid', strtolower($uuid))->exists();
    }

    public function forget(Visitor $visitor): void
    {
        DB::transaction(function () use ($visitor) {
            if (! Visitor::whereKey($visitor->id)->lockForUpdate()->first()) {
                return; // Already forgotten by another request
            }
            foreach ($this->sums([$visitor->id]) as $row) {
                DB::table('visitor_totals')->upsert([$row], self::LINK, collect(self::NUMBERS)
                    ->mapWithKeys(fn ($name) => [$name => DB::raw("visitor_totals.$name + {$row[$name]}")])->all());
            }
            VisitorEvent::where('visitor_id', $visitor->id)->delete();
            Visitor::whereKey($visitor->id)->delete();
        }, 3);
    }

    /**
     * Started by the traffic of the shop, at most once an hour, so that it does not depend on a scheduler on the server.
     */
    public function forgetOld(): void
    {
        if (Cache::add('old-visitors-forgotten', true, now()->addHour())) {
            Visitor::where('created_at', '<', now()->subMonths(self::MONTHS))->orderBy('id')->limit(200)->get()
                ->each(fn (Visitor $visitor) => $this->forget($visitor));
        }
    }

    /**
     * All visitors by the month and the link of their first visit, the forgotten ones included.
     */
    public function totals(): Collection
    {
        $rows = DB::table('visitor_totals')->get([...self::LINK, ...self::NUMBERS])->map(fn ($row) => ['month' => substr($row->month, 0, 10)] + (array) $row);
        Visitor::select('id')->chunkById(1000, function ($visitors) use (&$rows) {
            $rows = $rows->concat($this->sums($visitors->modelKeys()));
        });

        return $this->group($rows)->sortBy([['month', 'desc'], ['ordered', 'desc'], ['visitors', 'desc']])->values();
    }

    private function sums(array $ids): Collection
    {
        $visitors = DB::table('visitor_events')->whereIn('visitor_id', $ids)->groupBy('visitor_id')->selectRaw("min(id) as first_id, min(created_at) as first_at,
            sum(case when event = 'visit' then 1 else 0 end) as visits, max(case when event = 'add_to_cart' then 1 else 0 end) as added,
            min(case when event = 'order' then created_at end) as ordered_at")->get();
        $links = DB::table('visitor_events')->whereIn('id', $visitors->pluck('first_id'))->get(['id', 'source', 'campaign'])->keyBy('id');
        $day = fn (string $time) => Carbon::parse($time)->timezone(ShopStats::TIMEZONE)->startOfDay();

        return $this->group($visitors->map(fn ($visitor) => [
            'month' => $day($visitor->first_at)->startOfMonth()->toDateString(),
            'source' => $links[$visitor->first_id]->source,
            'campaign' => $links[$visitor->first_id]->campaign,
            'visitors' => 1,
            'visits' => $visitor->visits,
            'added' => $visitor->added,
            'ordered' => $visitor->ordered_at ? 1 : 0,
            'days_to_order' => $visitor->ordered_at ? round($day($visitor->first_at)->diffInDays($day($visitor->ordered_at))) : 0,
        ]));
    }

    private function group(Collection $rows): Collection
    {
        return $rows->groupBy(fn ($row) => $row['month'].'|'.$row['source'].'|'.$row['campaign'])->map(fn ($same) => Arr::only($same[0], self::LINK)
            + collect(self::NUMBERS)->mapWithKeys(fn ($name) => [$name => (int) $same->sum($name)])->all())->values();
    }
}
