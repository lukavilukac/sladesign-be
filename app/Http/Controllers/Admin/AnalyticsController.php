<?php

namespace App\Http\Controllers\Admin;

use App\Models\Category\Category;
use App\Models\Order\Order;
use App\Models\OrderLine\OrderLine;
use App\Models\Product\Product;
use App\Models\Stats\LinkTag;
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
                'unsuccessful' => (clone $orders)->whereIn('order_status_id', Order::UNSUCCESSFUL)->count(),
                'value' => (float) (clone $orders)->whereNotIn('order_status_id', Order::UNSUCCESSFUL)->sum('price'),
            ],
            'days' => $days,
            'sources' => $this->sources($stats),
            'sites' => $stats()->where('event', 'visit')->where('source', 'other')->where('detail', '!=', '')->groupBy('detail')
                ->selectRaw('detail as name, sum(total) as visits')->orderByDesc('visits')->limit(10)->get(),
            'tags' => $this->tags($stats),
            'savedTags' => LinkTag::latest('id')->get(['id', 'name']),
            'pages' => [
                'categories' => Category::orderBy('name')->get(['id', 'name', 'slug']),
                'products' => Product::orderBy('name')->get(['id', 'name', 'slug']),
            ],
            'products' => $this->products($stats, $orders),
            'details' => $stats()->whereIn('event', ['add_to_cart', 'view_cart', 'checkout_error', 'link_consent'])->groupBy('event', 'detail')
                ->selectRaw('event, detail, sum(total) as total')->orderByDesc('total')->get()->groupBy('event'),
            'shopUrl' => config('shop.url'),
        ]);
    }

    public function createTag(Request $request)
    {
        $request->validate(['name' => 'required|string'], [], ['name' => 'tag']);
        $request->merge(['name' => LinkTag::nameFrom($request->input('name'))]);
        $data = $request->validate(['name' => 'required|max:60|unique:link_tags'], [
            'name.required' => 'Use letters or numbers in the tag.',
            'name.unique' => 'You already have this tag.',
        ], ['name' => 'tag']);

        $tag = LinkTag::create($data);
        session()->flash('message', "Tag $tag->name added!");

        return back();
    }

    public function deleteTag($id)
    {
        $tag = LinkTag::findOrFail($id);
        $tag->delete();
        session()->flash('message', "Tag $tag->name deleted!");

        return back();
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

    /**
     * What each tag brought, by the place of its link and by product. Links without a tag, like the one on the profile,
     * are together under an empty name. For sources that need no link, like Google, the later steps are not known.
     */
    private function tags(callable $stats): array
    {
        $total = fn (string $event) => "sum(case when event = '$event' then total else 0 end)";
        $numbers = fn ($rows) => [
            'visits' => (int) $rows->sum('visits'), 'orders' => (int) $rows->sum('orders'), 'value' => (float) $rows->sum('value'),
            'added' => (int) $rows->sum('added'), 'checkouts' => (int) $rows->sum('checkouts'),
        ];

        $tags = $stats()->where('source', '!=', '')->groupBy('campaign', 'source', 'ad')
            ->selectRaw("campaign, source, ad, {$total('visit')} as visits, {$total('add_to_cart')} as added, {$total('begin_checkout')} as checkouts, "
                .$total(ShopStats::ORDER).' as orders, sum(amount) as value')
            ->orderByDesc('orders')->orderByDesc('visits')->limit(1000)->get()
            ->filter(fn ($row) => $row->campaign.$row->ad !== '' || $row->orders > 0 || ! in_array($row->source, ['google', 'direct', 'other']))
            ->groupBy('campaign')->map(fn ($places, $name) => ['name' => (string) $name] + $numbers($places) + [
                'places' => $places->map(fn ($place) => ['name' => VisitSource::LABELS[$place->source] ?? $place->source, 'ad' => $place->ad] + $numbers(collect([$place])))->values(),
            ])
            ->sortBy([fn ($a, $b) => ($a['name'] === '') <=> ($b['name'] === ''), ['orders', 'desc'], ['visits', 'desc']])->take(100)->values();

        $products = $stats()->whereIn('campaign', $tags->pluck('name')->filter())->where('product_id', '>', 0)->groupBy('campaign', 'product_id')
            ->selectRaw("campaign, product_id, {$total('add_to_cart')} as added, {$total(ShopStats::ORDERED_PRODUCT)} as ordered")
            ->orderByDesc('ordered')->orderByDesc('added')->get();
        $names = Product::withTrashed()->whereKey($products->pluck('product_id')->unique())->pluck('name', 'id');
        $saved = LinkTag::pluck('name')->flip();

        return $tags->map(fn ($tag) => $tag + [
            'saved' => $saved->has($tag['name']),
            'products' => $products->whereStrict('campaign', $tag['name'])->map(fn ($row) => [
                'name' => $names[$row->product_id] ?? '', 'added' => (int) $row->added, 'ordered' => (int) $row->ordered,
            ])->values(),
        ])->all();
    }

    private function products(callable $stats, Builder $orders): array
    {
        $counted = $stats()->whereIn('event', ['view_product', 'add_to_cart'])->groupBy('product_id', 'event')
            ->selectRaw('product_id, event, sum(total) as total')->get()->groupBy('product_id');
        $ordered = OrderLine::whereIn('order_id', (clone $orders)->whereNotIn('order_status_id', Order::UNSUCCESSFUL)->select('id'))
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
