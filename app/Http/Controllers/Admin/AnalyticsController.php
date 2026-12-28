<?php

namespace App\Http\Controllers\Admin;

use App\Models\Order\Order;
use App\Models\OrderLine\OrderLine;
use App\Models\Product\Product;
use App\Models\Stats\ShopStats;
use App\Models\Stats\VisitSource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class AnalyticsController
{
    private const MAX_DAYS = 366;

    public function index(Request $request)
    {
        $request->validate(['from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d']);
        $today = now(ShopStats::TIMEZONE)->startOfDay();
        $to = $request->filled('to') ? Carbon::parse($request->input('to'), ShopStats::TIMEZONE)->min($today) : $today->copy();
        $from = $request->filled('from') ? Carbon::parse($request->input('from'), ShopStats::TIMEZONE) : $to->copy()->subDays(29);
        $from = $from->min($to)->max($to->copy()->subDays(self::MAX_DAYS - 1));

        $stats = fn () => DB::table('shop_stats')->whereBetween('day', [$from->toDateString(), $to->toDateString()]);
        $orders = Order::whereBetween('created_at', [$from->copy()->utc(), $to->copy()->endOfDay()->utc()])
            ->whereDoesntHave('user', fn (Builder $user) => $user->where('is_admin', 1));

        $visits = $stats()->where('event', 'visit')->groupBy('day')->selectRaw('day, sum(total) as total')->pluck('total', 'day');
        $days = [];
        for ($day = $from->copy(); $day <= $to; $day->addDay()) {
            $days[] = ['day' => $day->toDateString(), 'visits' => (int) ($visits[$day->toDateString()] ?? 0)];
        }

        return Inertia::render('Admin/Analytics/Analytics', [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'today' => $today->toDateString(),
            'countedSince' => DB::table('shop_stats')->min('day'),
            'totals' => $stats()->groupBy('event')->selectRaw('event, sum(total) as total')->pluck('total', 'event')->map(fn ($total) => (int) $total),
            'orders' => [
                'count' => (clone $orders)->count(),
                'failed' => (clone $orders)->where('order_status_id', Order::FAILED)->count(),
                'value' => (float) (clone $orders)->where('order_status_id', '!=', Order::FAILED)->sum('price'),
            ],
            'days' => $days,
            'sources' => $this->sources($stats),
            'sites' => $stats()->where('source', 'other')->where('detail', '!=', '')->groupBy('detail')
                ->selectRaw('detail as name, sum(total) as visits')->orderByDesc('visits')->limit(10)->get(),
            'campaigns' => $stats()->where('event', 'visit')->where(fn ($query) => $query->where('campaign', '!=', '')->orWhere('ad', '!=', ''))
                ->groupBy('source', 'campaign', 'ad')->selectRaw('source, campaign, ad, sum(total) as visits')
                ->orderByDesc('visits')->limit(50)->get()
                ->map(fn ($row) => ['source' => VisitSource::LABELS[$row->source] ?? $row->source, 'campaign' => $row->campaign, 'ad' => $row->ad, 'visits' => (int) $row->visits]),
            'products' => $this->products($stats, $orders),
            'details' => $stats()->whereIn('event', ['add_to_cart', 'view_cart', 'checkout_error'])->groupBy('event', 'detail')
                ->selectRaw('event, detail, sum(total) as total')->orderByDesc('total')->get()->groupBy('event'),
            'shopUrl' => config('shop.url'),
        ]);
    }

    private function sources(callable $stats): array
    {
        $rows = $stats()->where('event', 'visit')->groupBy('source', 'device')->selectRaw('source, device, sum(total) as visits')->get();

        return $rows->groupBy('source')->map(fn ($devices, $source) => [
            'name' => VisitSource::LABELS[$source] ?? $source,
            'visits' => (int) $devices->sum('visits'),
            'phone' => (int) $devices->where('device', 'phone')->sum('visits'),
        ])->sortByDesc('visits')->values()->all();
    }

    private function products(callable $stats, Builder $orders): array
    {
        $counted = $stats()->whereIn('event', ['view_product', 'add_to_cart'])->groupBy('product_id', 'event')
            ->selectRaw('product_id, event, sum(total) as total')->get()->groupBy('product_id');
        $ordered = OrderLine::whereIn('order_id', (clone $orders)->where('order_status_id', '!=', Order::FAILED)->select('id'))
            ->groupBy('product_id')->selectRaw('product_id, sum(quantity) as total')->pluck('total', 'product_id');

        return Product::withTrashed()->findMany($counted->keys()->merge($ordered->keys())->unique())
            ->map(fn (Product $product) => [
                'id' => $product->id,
                'name' => $product->name,
                'views' => (int) $counted->get($product->id)?->where('event', 'view_product')->sum('total'),
                'added' => (int) $counted->get($product->id)?->where('event', 'add_to_cart')->sum('total'),
                'ordered' => (int) ($ordered[$product->id] ?? 0),
            ])
            ->sortBy([['views', 'desc'], ['added', 'desc'], ['ordered', 'desc']])->take(50)->values()->all();
    }
}
