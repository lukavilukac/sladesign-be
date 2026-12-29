<?php

namespace Tests\Feature;

use App\Models\Image\ProductImage\ProductImage;
use App\Models\Order\Order;
use App\Models\Order\OrderAttempt;
use App\Models\Product\Product;
use App\Models\Stats\Visitor;
use App\Models\Stats\VisitorEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class VisitorTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) Mobile/15E148';

    private const STORY = ['utm_source' => 'instagram', 'utm_medium' => 'story', 'utm_campaign' => 'masne'];

    private Product $product;

    private string $uuid;

    protected function setUp(): void
    {
        parent::setUp();
        config(['error-notifications.enabled' => false, 'shop.hosts' => ['shop.test']]);
        Mail::fake();
        Cache::flush();
        $image = ProductImage::create(['path' => '/storage/test.jpg']);
        $this->product = Product::create(['name' => 'Masna', 'slug' => 'masna', 'description' => 'Test', 'price' => 100, 'product_image_id' => $image->id]);
        $this->uuid = (string) Str::uuid();
    }

    private function send(array $data, ?string $visitor = null)
    {
        return $this->call('POST', '/api/stats', server: ['HTTP_ORIGIN' => 'https://shop.test', 'HTTP_USER_AGENT' => self::PHONE],
            content: json_encode($data + ['visitor' => $visitor ?? $this->uuid]))->assertNoContent();
    }

    private function accept(array $more = [], ?string $visitor = null)
    {
        return $this->send(['event' => 'link_consent', 'detail' => 'yes'] + self::STORY + $more, $visitor);
    }

    private function forget(string $body)
    {
        return $this->call('POST', '/api/visitors/forget', content: $body)->assertNoContent();
    }

    private function order(mixed $visitor, array $changes = [])
    {
        return $this->withHeader('User-Agent', self::PHONE)->postJson('/api/orders/create', $changes + [
            'checkout_id' => (string) Str::uuid(), 'link' => self::STORY, 'visitor' => $visitor,
            'email_address' => 'customer@example.com', 'first_name' => 'Test', 'last_name' => 'Customer',
            'country_name' => 'Serbia', 'country_code' => '381', 'city' => 'Beograd', 'address' => 'Test 123',
            'phone_number' => '601234567', 'apartment' => null, 'price' => 100,
            'order_lines' => [['product_id' => $this->product->id, 'quantity' => 1, 'price' => 100, 'modifier_ids' => []]],
        ]);
    }

    private function admin(string $address)
    {
        return $this->actingAs(User::factory()->admin()->create())->get($address)->assertOk();
    }

    private function events(): array
    {
        return VisitorEvent::orderBy('id')->pluck('event')->all();
    }

    public function test_a_visitor_is_followed_from_the_answer_to_the_order(): void
    {
        $this->travelTo('2026-12-26 17:02:00');
        $this->accept(['product_id' => $this->product->id]);
        $this->send(['event' => 'add_to_cart', 'product_id' => $this->product->id, 'detail' => 'product']);
        $this->accept(); // Again at the bottom of the page: not a new visit
        $this->travelTo('2026-12-28 19:15:00');
        $this->send(['event' => 'visit']);
        $this->send(['event' => 'checkout_error', 'detail' => 'server']);
        $this->order($this->uuid)->assertCreated();

        $this->assertSame(['visit', 'view_product', 'add_to_cart', 'visit', 'checkout_error', 'order'], $this->events());
        $visitor = Visitor::sole();
        $order = Order::sole();
        $this->admin("/admin/visitors/$visitor->id")->assertDontSee($this->uuid)->assertInertia(fn (Assert $page) => $page
            ->where('visitor.label', '#'.strtoupper(substr($this->uuid, 0, 6)))
            ->where('events.0.place', 'Instagram Story')->where('events.0.tag', 'masne')
            ->where('events.1.product', 'Masna')->where('events.3.place', 'Direct or unknown')
            ->where('events.5.order.number', $order->order_number)->where('events.5.tag', 'masne'));
        $this->admin("/admin/orders/$order->id")->assertInertia(fn (Assert $page) => $page
            ->where('visitor.id', $visitor->id)->where('visitor.place', 'Instagram Story')->where('visitor.tag', 'masne')->where('visitor.visits', 2));
        $this->admin('/admin/visitors')->assertDontSee($this->uuid)->assertInertia(fn (Assert $page) => $page
            ->where('visitors.data.0.visits', 2)->where('visitors.data.0.added', 1)->where('visitors.data.0.orders.0.id', $order->id)
            ->where('visitors.data.0.last_seen', '2026-12-28T19:15:00.000000Z')
            ->where('totals', [['place' => 'Instagram Story', 'month' => '2026-12-01', 'source' => 'instagram_story', 'campaign' => 'masne',
                'visitors' => 1, 'visits' => 2, 'added' => 1, 'ordered' => 1, 'days_to_order' => 2]]));
        // The totals for everybody are counted as before
        $this->assertEquals(1, DB::table('shop_stats')->where('event', 'visit')->sum('total'));
        $this->assertEquals(1, DB::table('shop_stats')->where('event', 'order')->sum('total'));
    }

    public function test_nobody_is_followed_without_a_yes(): void
    {
        $this->send(['event' => 'visit', 'visitor' => null] + self::STORY);
        $this->send(['event' => 'link_consent', 'detail' => 'no', 'visitor' => null]);
        $this->send(['event' => 'visit'], 'ana@example.com');
        $this->send(['event' => 'view_product', 'product_id' => $this->product->id]); // An ID that never came with a visit
        $this->order(null)->assertCreated();
        $this->order(['x'], ['email_address' => 'other@example.com'])->assertCreated();

        $this->assertSame(0, Visitor::count());
        $this->assertSame(0, VisitorEvent::count());
        $this->admin('/admin/orders/'.Order::first()->id)->assertInertia(fn (Assert $page) => $page->where('visitor', null));
    }

    public function test_a_visitor_whose_answer_was_lost_is_followed_from_the_next_visit(): void
    {
        $this->send(['event' => 'visit'], strtoupper($this->uuid));
        $this->order($this->uuid, ['link' => []])->assertCreated();
        $this->assertSame(['visit', 'order'], $this->events());
        $this->assertSame(1, Visitor::count());
    }

    public function test_only_the_history_of_the_visitor_knows_about_the_order(): void
    {
        $this->accept();
        $this->order($this->uuid)->assertCreated();
        $kept = json_encode([DB::table('orders')->get(), OrderAttempt::all(), DB::table('activity_log')->get(), DB::table('shop_stats')->get()]);
        $this->assertStringNotContainsString($this->uuid, $kept);
        $this->assertStringNotContainsString('visitor', $kept);
    }

    public function test_taking_the_consent_back_leaves_only_the_totals(): void
    {
        $this->travelTo('2026-12-31 23:30:00'); // Already January in Serbia
        $other = (string) Str::uuid();
        $this->accept();
        $this->accept(visitor: $other);
        $this->travelTo('2027-01-04 10:00:00');
        $this->order($this->uuid)->assertCreated();
        $totals = null;
        $this->admin('/admin/visitors')->assertInertia(function (Assert $page) use (&$totals) {
            $totals = $page->toArray()['props']['totals'];
        });
        $this->assertSame(['2027-01-01', 2, 1, 3], [$totals[0]['month'], $totals[0]['visitors'], $totals[0]['ordered'], $totals[0]['days_to_order']]);

        foreach ([$this->uuid, $this->uuid, $other, 'nonsense', ''] as $body) {
            $this->forget($body);
        }
        $this->assertSame([0, 0, 1, 1], [Visitor::count(), VisitorEvent::count(), DB::table('visitor_totals')->count(), Order::count()]);
        $this->assertStringNotContainsString($this->uuid, json_encode(DB::table('visitor_totals')->get()));
        $this->admin('/admin/visitors')->assertInertia(fn (Assert $page) => $page->where('totals', $totals)->where('visitors.data', []));
        $this->admin('/admin/orders/'.Order::sole()->id)->assertInertia(fn (Assert $page) => $page->where('visitor', null));
    }

    public function test_the_history_is_deleted_after_a_year(): void
    {
        $this->accept();
        $this->travel(11)->months();
        $this->send(['event' => 'visit']);
        $this->assertSame(1, Visitor::count());
        $this->travel(2)->months();
        $this->send(['event' => 'visit', 'visitor' => null]); // Anyone who opens the shop starts it
        $this->assertSame(0, Visitor::count());
        $this->assertEquals(2, DB::table('visitor_totals')->sum('visits'));
    }

    public function test_the_list_can_be_filtered(): void
    {
        [$left, $looked] = [(string) Str::uuid(), (string) Str::uuid()];
        foreach ([$this->uuid, $left] as $visitor) {
            $this->accept(visitor: $visitor);
            $this->send(['event' => 'add_to_cart', 'product_id' => $this->product->id, 'detail' => 'card'], $visitor);
        }
        $this->accept(['utm_campaign' => 'x'], $looked);
        $this->send(['event' => 'visit', 'utm_campaign' => 'rajfovi'] + self::STORY, $looked);
        $this->order($this->uuid)->assertCreated();

        $id = fn (string $uuid) => Visitor::where('uuid', $uuid)->sole()->id;
        foreach (['' => [$looked, $left, $this->uuid], '?show=ordered' => [$this->uuid], '?show=left' => [$left],
            '?tag=rajfovi' => [$looked], '?tag=rajfovi&show=ordered' => [], '?tag=masne&show=ordered' => [$this->uuid]] as $query => $expected) {
            $this->admin('/admin/visitors'.$query)->assertInertia(fn (Assert $page) => $page
                ->where('visitors.data', fn ($rows) => $rows->pluck('id')->sort()->values()->all() === collect($expected)->map($id)->sort()->values()->all())
                ->where('tags', ['masne', 'rajfovi']));
        }
    }

    public function test_an_admin_can_delete_a_history_and_nobody_else_can_see_it(): void
    {
        $this->accept();
        $id = Visitor::sole()->id;
        foreach (['/admin/visitors', "/admin/visitors/$id"] as $address) {
            $this->get($address)->assertRedirect('/login');
        }
        $this->delete("/admin/visitors/$id")->assertRedirect('/login');
        $this->actingAs(User::factory()->create())->get("/admin/visitors/$id");
        $this->delete("/admin/visitors/$id");
        $this->assertSame(1, Visitor::count());

        $this->actingAs(User::factory()->admin()->create())->delete("/admin/visitors/$id")->assertRedirect('/admin/visitors');
        $this->assertSame(0, Visitor::count());
        $this->assertSame(1, DB::table('visitor_totals')->count());
    }

    public function test_an_order_is_saved_when_the_history_does_not_work(): void
    {
        VisitorEvent::creating(fn () => throw new \RuntimeException($this->uuid));
        $this->order($this->uuid)->assertCreated();
        $this->assertSame(1, Order::count());
    }
}
