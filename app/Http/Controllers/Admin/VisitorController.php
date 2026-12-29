<?php

namespace App\Http\Controllers\Admin;

use App\Models\Order\Order;
use App\Models\Stats\ShopStats;
use App\Models\Stats\Visitor;
use App\Models\Stats\VisitorEvent;
use App\Models\Stats\VisitorHistory;
use App\Models\Stats\VisitSource;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;

class VisitorController
{
    public function index(Request $request, VisitorHistory $history)
    {
        $filters = $request->validate(['tag' => 'nullable|string|max:100', 'show' => 'nullable|in:ordered,left']);
        $event = fn (string $name) => fn ($query) => $query->where('event', $name);

        $visitors = Visitor::query()
            ->when($filters['tag'] ?? null, fn ($query, $tag) => $query->whereHas('events', fn ($events) => $events->where('campaign', $tag)))
            ->when($filters['show'] ?? null, fn ($query, $show) => $show === 'ordered'
                ? $query->whereHas('events', $event(ShopStats::ORDER))
                : $query->whereHas('events', $event('add_to_cart'))->whereDoesntHave('events', $event(ShopStats::ORDER)))
            ->withCount(['events as visits' => $event('visit'), 'events as added' => $event('add_to_cart')])
            ->withMax('events as last_seen', 'created_at')->orderByDesc('last_seen')->orderByDesc('id')
            ->paginate(25)->withQueryString();

        $first = VisitorEvent::whereIn('id', VisitorEvent::whereIn('visitor_id', $visitors->modelKeys())->groupBy('visitor_id')->selectRaw('min(id)'))
            ->get()->keyBy('visitor_id');
        $orders = VisitorEvent::whereIn('visitor_id', $visitors->modelKeys())->whereNotNull('order_id')
            ->with('order:id,order_number,price')->orderBy('id')->get()->groupBy('visitor_id');

        return Inertia::render('Admin/Visitors/Visitors', [
            'visitors' => $visitors->through(fn (Visitor $visitor) => [
                'id' => $visitor->id,
                'label' => $visitor->label(),
                'place' => $first->get($visitor->id)?->place() ?? '',
                'tag' => $first->get($visitor->id)?->campaign ?? '',
                'visits' => (int) $visitor->visits,
                'added' => (int) $visitor->added,
                'orders' => $orders->get($visitor->id, collect())->map(fn ($event) => $this->order($event->order))->values(),
                'last_seen' => $visitor->last_seen ? Carbon::parse($visitor->last_seen)->toISOString() : null,
            ]),
            'filters' => $filters,
            'tags' => VisitorEvent::where('campaign', '!=', '')->distinct()->orderBy('campaign')->pluck('campaign'),
            'totals' => $history->totals()->take(100)->map(fn ($row) => ['place' => VisitSource::LABELS[$row['source']] ?? $row['source']] + $row)->values(),
        ]);
    }

    public function show(Visitor $visitor)
    {
        return Inertia::render('Admin/Visitors/Visitor', [
            'visitor' => ['id' => $visitor->id, 'label' => $visitor->label()],
            'events' => $visitor->events()->with('product:id,name', 'order:id,order_number,price')->orderBy('id')->get()->map(fn (VisitorEvent $event) => [
                'id' => $event->id,
                'event' => $event->event,
                'place' => $event->place(),
                'tag' => $event->campaign,
                'ad' => $event->ad,
                'detail' => $event->detail,
                'product' => $event->product?->name,
                'order' => $event->order ? $this->order($event->order) : null,
                'created_at' => $event->created_at,
            ]),
        ]);
    }

    /**
     * For a customer who asks the shop to delete the data. The order stays.
     */
    public function delete(Visitor $visitor, VisitorHistory $history)
    {
        $history->forget($visitor);
        session()->flash('message', 'History of visitor '.$visitor->label().' deleted!');

        return to_route('admin.visitors.index');
    }

    private function order(Order $order): array
    {
        return ['id' => $order->id, 'number' => $order->order_number, 'price' => (float) $order->price];
    }
}
