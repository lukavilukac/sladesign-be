<?php

namespace Tests\Feature;

use App\Models\Image\ProductImage\ProductImage;
use App\Models\Order\Order;
use App\Models\Order\OrderAttempt;
use App\Models\Product\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) Mobile/15E148';

    private const COMPUTER = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/140.0';

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        config(['error-notifications.enabled' => false, 'shop.hosts' => ['shop.test']]);
        Mail::fake();
        $image = ProductImage::create(['path' => '/storage/test.jpg']);
        $this->product = Product::create(['name' => 'Masna', 'slug' => 'masna', 'description' => 'Test', 'price' => 100, 'product_image_id' => $image->id]);
    }

    private function send(array|string $data, string $userAgent = self::PHONE, ?string $origin = 'https://shop.test')
    {
        return $this->call('POST', '/api/stats', server: array_filter([
            'HTTP_ORIGIN' => $origin, 'HTTP_USER_AGENT' => $userAgent, 'CONTENT_TYPE' => 'text/plain;charset=UTF-8',
        ]), content: is_array($data) ? json_encode($data) : $data)->assertNoContent();
    }

    private function page(string $query = '')
    {
        return $this->actingAs(User::factory()->admin()->create())->get('/admin/analytics'.$query)->assertOk();
    }

    private const STORY = ['utm_source' => 'instagram', 'utm_medium' => 'story', 'utm_campaign' => 'novogodišnje-mašne'];

    private function order(mixed $link, array $changes = [], string $userAgent = self::PHONE)
    {
        return $this->withHeader('User-Agent', $userAgent)->postJson('/api/orders/create', $changes + [
            'checkout_id' => (string) Str::uuid(), 'link' => $link,
            'email_address' => 'customer@example.com', 'first_name' => 'Test', 'last_name' => 'Customer',
            'country_name' => 'Serbia', 'country_code' => '381', 'city' => 'Beograd', 'address' => 'Test 123',
            'phone_number' => '601234567', 'apartment' => null, 'price' => 100,
            'order_lines' => [['product_id' => $this->product->id, 'quantity' => 1, 'price' => 100, 'modifier_ids' => []]],
        ]);
    }

    public static function sources(): array
    {
        $ig = ['utm_source' => 'instagram'];

        return [
            'ad on Instagram' => ['instagram_ad', '', ['utm_source' => 'ig', 'utm_medium' => 'paid', 'utm_campaign' => '120', 'utm_content' => '340']],
            'ad on Facebook' => ['facebook_ad', '', ['utm_source' => 'fb', 'utm_medium' => 'paid']],
            'story' => ['instagram_story', '', $ig + ['utm_medium' => 'story']],
            'bio' => ['instagram_bio', '', $ig + ['utm_medium' => 'bio']],
            'bio, tagged by Instagram' => ['instagram_bio', '', ['utm_source' => 'ig', 'utm_medium' => 'social', 'utm_content' => 'link_in_bio']],
            'dm' => ['instagram_dm', '', $ig + ['utm_medium' => 'dm']],
            'post' => ['instagram_post', '', $ig + ['utm_medium' => 'post']],
            'Instagram without parameters' => ['instagram', '', ['referrer' => 'l.instagram.com']],
            'Instagram app without a referrer' => ['instagram', '', [], self::PHONE.' Instagram 300.0'],
            'Facebook' => ['facebook', '', ['referrer' => 'lm.facebook.com']],
            'Google' => ['google', '', ['referrer' => 'www.google.co.uk']],
            'direct' => ['direct', '', []],
            'another site' => ['other', 'blog.example', ['referrer' => 'blog.example']],
            'a site that only looks like Instagram' => ['other', 'notinstagram.com', ['referrer' => 'notinstagram.com']],
            'newsletter' => ['other', 'newsletter', ['utm_source' => 'Newsletter', 'referrer' => 'www.google.com']],
        ];
    }

    #[DataProvider('sources')]
    public function test_the_source_of_a_visit_is_recognized(string $source, string $detail, array $data, string $userAgent = self::PHONE): void
    {
        $this->send(['event' => 'visit'] + $data, $userAgent);
        $row = DB::table('shop_stats')->sole();
        $this->assertSame([$source, $detail], [$row->source, $row->detail]);
        $this->assertSame(str_ends_with($source, '_ad') ? ($data['utm_content'] ?? '') : '', $row->ad);
    }

    public function test_the_same_events_are_added_up_in_one_row_per_day_in_serbia(): void
    {
        $this->travelTo('2026-12-28 22:30:00'); // 23:30 in Serbia
        $this->send(['event' => 'visit']);
        $this->send(['event' => 'visit']);
        $this->send(['event' => 'visit'], self::COMPUTER);
        $this->travelTo('2026-12-28 23:30:00');
        $this->send(['event' => 'visit']);

        $rows = DB::table('shop_stats')->orderBy('id')->get(['day', 'device', 'total'])->map(fn ($row) => array_values((array) $row))->all();
        $this->assertEquals([['2026-12-28', 'phone', 2], ['2026-12-28', 'computer', 1], ['2026-12-29', 'phone', 1]], $rows);
    }

    public function test_only_valid_events_from_the_shop_are_counted(): void
    {
        foreach ([null, 'https://example.com', 'http://localhost:3000'] as $origin) {
            $this->send(['event' => 'visit'], origin: $origin);
        }
        $this->send(['event' => 'visit'], 'Mozilla/5.0 (compatible; Googlebot/2.1)');
        $this->send(['event' => 'visit'], 'facebookexternalhit/1.1');
        foreach (['', 'text', '[]', '1', ['event' => 'other'], ['event' => ['visit']], ['event' => 'add_to_cart', 'detail' => 'card', 'product_id' => 999],
            ['event' => 'add_to_cart', 'detail' => 'wrong', 'product_id' => $this->product->id], ['event' => 'view_product', 'product_id' => ['1']],
            ['event' => 'view_product'], ['event' => 'checkout_error']] as $data) {
            $this->send($data);
        }
        $this->assertDatabaseCount('shop_stats', 0);
    }

    public function test_personal_details_from_a_link_are_not_stored(): void
    {
        $this->send(['event' => 'visit', 'utm_source' => 'ana@example.com', 'utm_campaign' => 'ana@example.com', 'referrer' => 'x.com/?email=ana',
            'email' => 'ana@example.com', 'phone' => '601234567']);
        $row = (array) DB::table('shop_stats')->sole();
        $this->assertSame('direct', $row['source']);
        $this->assertStringNotContainsString('ana', implode('|', $row));
        $this->assertStringNotContainsString('601234567', implode('|', $row));
        $this->assertStringNotContainsString('127.0.0.1', implode('|', $row));
        $this->assertSame(['id', 'day', 'event', 'source', 'campaign', 'ad', 'detail', 'device', 'product_id', 'total', 'amount'], Schema::getColumnListing('shop_stats'));
    }

    public function test_invented_campaigns_cannot_fill_the_table(): void
    {
        $day = now('Europe/Belgrade')->toDateString();
        DB::table('shop_stats')->insert(array_map(fn ($i) => ['day' => $day, 'event' => 'visit', 'source' => 'other', 'campaign' => "c$i", 'device' => 'phone', 'total' => 1], range(1, 500)));
        $this->send(['event' => 'visit', 'utm_source' => 'ig', 'utm_medium' => 'paid', 'utm_campaign' => 'new', 'utm_content' => '1']);
        $this->send(['event' => 'visit', 'utm_source' => 'ig', 'utm_medium' => 'paid', 'utm_campaign' => 'newer', 'utm_content' => '2']);
        $this->assertDatabaseCount('shop_stats', 501);
        $this->assertDatabaseHas('shop_stats', ['source' => 'instagram_ad', 'campaign' => '', 'ad' => '', 'total' => 2]);

        // The other events have their own limit, so they still have room for the name.
        $this->send(['event' => 'begin_checkout'] + self::STORY);
        $this->order(self::STORY)->assertCreated();
        $this->assertSame(2, DB::table('shop_stats')->where('campaign', self::STORY['utm_campaign'])->count());

        DB::table('shop_stats')->insert(array_map(fn ($i) => ['day' => $day, 'event' => 'order', 'source' => 'other', 'campaign' => "c$i", 'total' => 1], range(1, 500)));
        $this->order(['utm_campaign' => 'new'] + self::STORY)->assertCreated();
        $this->assertDatabaseHas('shop_stats', ['event' => 'order', 'source' => 'instagram_story', 'campaign' => '', 'total' => 1, 'amount' => 100]);
    }

    public function test_steps_and_orders_are_added_to_the_link_that_brought_the_customer(): void
    {
        $this->send(['event' => 'visit'] + self::STORY);
        $this->send(['event' => 'view_product', 'product_id' => $this->product->id] + self::STORY);
        $this->send(['event' => 'add_to_cart', 'detail' => 'product', 'product_id' => $this->product->id] + self::STORY);
        $this->send(['event' => 'view_cart', 'detail' => 'header'] + self::STORY);
        $this->send(['event' => 'begin_checkout'] + self::STORY);
        $this->send(['event' => 'checkout_error', 'detail' => 'server'] + self::STORY);
        $this->order(self::STORY)->assertCreated();
        $this->order(self::STORY, ['order_lines' => [['product_id' => $this->product->id, 'quantity' => 3, 'price' => 100, 'modifier_ids' => []]], 'price' => 300])->assertCreated();

        $rows = DB::table('shop_stats')->where('source', '!=', '')->orderBy('id')->get()
            ->map(fn ($row) => [$row->event, $row->source, $row->campaign, (int) $row->total, (float) $row->amount])->all();
        $name = self::STORY['utm_campaign'];
        $this->assertSame([
            ['visit', 'instagram_story', $name, 1, 0.0],
            ['add_to_cart', 'instagram_story', $name, 1, 0.0],
            ['begin_checkout', 'instagram_story', $name, 1, 0.0],
            ['order', 'instagram_story', $name, 2, 400.0],
        ], $rows);
        $this->assertSame(3, DB::table('shop_stats')->where('source', '')->count());
        $this->assertSame(400.0, (float) Order::sum('price'));
    }

    public function test_a_repeated_order_is_added_once(): void
    {
        $checkout = ['checkout_id' => (string) Str::uuid()];
        $this->order(self::STORY, $checkout)->assertStatus(201);
        $this->order(self::STORY, $checkout)->assertStatus(200);
        $this->order(['utm_campaign' => 'other'] + self::STORY, $checkout)->assertStatus(200); // The link does not make it a new order
        $this->assertSame([1], DB::table('shop_stats')->where('event', 'order')->pluck('total')->map(fn ($total) => (int) $total)->all());
        $this->assertDatabaseCount('orders', 1);
    }

    public function test_an_order_is_added_only_to_a_known_link(): void
    {
        $this->order([])->assertCreated(); // A customer who came directly
        $this->order(null)->assertCreated(); // The owner turned counting off
        $this->order(null, [], self::PHONE.' Instagram 300.0')->assertCreated();
        User::factory()->admin()->create(['email' => 'admin@example.com']);
        $this->order(self::STORY, ['email_address' => 'admin@example.com'])->assertCreated();
        $this->order(self::STORY, ['email_address' => 'wrong'])->assertUnprocessable();
        $this->assertDatabaseCount('shop_stats', 0);
        $this->travel(2)->minutes();

        $this->order([], [], self::PHONE.' Instagram 300.0')->assertCreated(); // A link without parameters, opened in the app
        $this->assertDatabaseHas('shop_stats', ['event' => 'order', 'source' => 'instagram', 'campaign' => '', 'total' => 1]);
        $this->assertDatabaseCount('shop_stats', 1);
    }

    public function test_a_wrong_link_or_a_broken_table_does_not_stop_an_order(): void
    {
        foreach (['text', ['utm_source' => ['x'], 'utm_campaign' => ['a' => 1]], ['utm_source' => 'instagram', 'utm_medium' => 'story', 'utm_campaign' => 'ana@example.com']] as $link) {
            $this->order($link)->assertCreated();
        }
        $this->assertSame(['instagram_story', ''], array_values((array) DB::table('shop_stats')->sole(['source', 'campaign'])));

        Schema::drop('shop_stats');
        $this->order(self::STORY)->assertCreated()->assertJsonStructure(['order_number']);
        $this->assertDatabaseCount('orders', 4);
    }

    public function test_the_order_does_not_remember_the_link(): void
    {
        $this->order(self::STORY)->assertCreated();
        $saved = json_encode([Order::with('user', 'shipping', 'order_lines')->get(), OrderAttempt::all(), DB::table('activity_log')->get()], JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('customer@example.com', $saved);
        foreach (['novogodi', 'instagram', 'utm_', 'story'] as $text) {
            $this->assertStringNotContainsString($text, $saved);
        }
    }

    public function test_the_shop_cannot_send_an_order_as_an_event(): void
    {
        $this->send(['event' => 'order', 'amount' => 1000000] + self::STORY);
        $this->assertDatabaseCount('shop_stats', 0);
    }

    public function test_counting_does_not_use_up_the_order_limit_and_has_its_own(): void
    {
        for ($i = 0; $i < 300; $i++) {
            $this->send(['event' => 'view_cart', 'detail' => 'header']);
        }
        $this->call('POST', '/api/stats')->assertTooManyRequests();
        $this->postJson('/api/orders/create', [])->assertUnprocessable();
        $this->assertDatabaseHas('shop_stats', ['event' => 'view_cart', 'total' => 300]);
    }

    public function test_a_broken_table_does_not_become_an_error(): void
    {
        config(['error-notifications.enabled' => true]);
        Schema::drop('shop_stats');
        $this->send(['event' => 'visit']);
        Mail::assertNothingSent();
    }

    public function test_the_admin_sees_the_totals_of_the_period(): void
    {
        $this->travelTo('2026-12-20 12:00:00');
        $this->send(['event' => 'visit']);
        $this->travelTo('2026-12-28 12:00:00');
        $this->send(['event' => 'visit', 'utm_source' => 'ig', 'utm_medium' => 'paid', 'utm_campaign' => '120', 'utm_content' => '340']);
        $this->send(['event' => 'visit', 'utm_source' => 'ig', 'utm_medium' => 'paid', 'utm_campaign' => '120', 'utm_content' => '340'], self::COMPUTER);
        $this->send(['event' => 'visit', 'referrer' => 'blog.example']);
        $this->send(['event' => 'view_product', 'product_id' => $this->product->id]);
        $this->send(['event' => 'add_to_cart', 'detail' => 'card', 'product_id' => $this->product->id]);
        $this->send(['event' => 'checkout_error', 'detail' => 'network']);
        foreach ([[Order::PENDING, false], [Order::FAILED, false], [Order::PENDING, true]] as [$status, $isAdmin]) {
            $user = $isAdmin ? User::factory()->admin()->create() : User::factory()->create();
            $order = Order::create(['user_id' => $user->id, 'order_date' => now(), 'price' => 200, 'order_status_id' => $status]);
            $order->order_lines()->create(['product_id' => $this->product->id, 'quantity' => 2, 'price' => 100]);
        }
        $this->product->delete(); // Still named in the statistics

        $this->page('?from=2026-12-22&to=2026-12-28')->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Analytics/Analytics')
            ->where('countedSince', '2026-12-20')
            ->has('days', 7)->where('days.0.visits', 0)->where('days.6', ['day' => '2026-12-28', 'visits' => 3])
            ->where('totals.visit', 3)
            ->where('sources.0', ['name' => 'Instagram ad', 'visits' => 2, 'phone' => 1])
            ->has('links', 1)
            ->where('links.0', ['source' => 'Instagram ad', 'campaign' => '120', 'ad' => '340', 'visits' => 2, 'added' => 0, 'checkouts' => 0, 'orders' => 0, 'value' => 0])
            ->where('sites.0.name', 'blog.example')
            ->where('orders.count', 2)->where('orders.failed', 1)->where('orders.value', 200)
            ->where('products', [['id' => $this->product->id, 'name' => 'Masna', 'views' => 1, 'added' => 1, 'ordered' => 2]])
            ->where('details.checkout_error.0.detail', 'network'));
        $this->page()->assertInertia(fn (Assert $page) => $page->has('days', 30)->where('totals.visit', 4));
        $this->page('?from=2000-01-01&to=2099-01-01')->assertInertia(fn (Assert $page) => $page->has('days', 366)->where('to', '2026-12-28'));
        $this->page('?from=2026-12-28&to=2026-12-01')->assertInertia(fn (Assert $page) => $page->has('days', 1));
    }

    public function test_the_admin_sees_what_each_link_brought(): void
    {
        $this->send(['event' => 'visit'] + self::STORY);
        $this->send(['event' => 'visit'] + self::STORY, self::COMPUTER);
        $this->send(['event' => 'add_to_cart', 'detail' => 'card', 'product_id' => $this->product->id] + self::STORY);
        $this->send(['event' => 'begin_checkout'] + self::STORY);
        $this->order(self::STORY)->assertCreated();
        foreach (range(1, 3) as $i) {
            $this->send(['event' => 'visit', 'utm_campaign' => 'snizenje'] + self::STORY);
        }
        $this->send(['event' => 'visit', 'utm_source' => 'instagram', 'utm_medium' => 'bio']);
        $this->send(['event' => 'visit', 'referrer' => 'www.google.com']);
        $this->send(['event' => 'visit', 'referrer' => 'blog.example']);
        $this->send(['event' => 'visit', 'utm_source' => 'tiktok']);
        $this->send(['event' => 'add_to_cart', 'detail' => 'card', 'product_id' => $this->product->id, 'utm_source' => 'tiktok']);
        $this->send(['event' => 'visit']);

        $row = fn (string $source, string $campaign, int ...$numbers) => ['source' => $source, 'campaign' => $campaign, 'ad' => '']
            + array_combine(['visits', 'added', 'checkouts', 'orders', 'value'], $numbers);
        $this->page()->assertInertia(fn (Assert $page) => $page
            ->where('links', [
                $row('Instagram Story', self::STORY['utm_campaign'], 2, 1, 1, 1, 100),
                $row('Instagram Story', 'snizenje', 3, 0, 0, 0, 0),
                $row('Instagram profile link', '', 1, 0, 0, 0, 0),
            ])
            ->where('totals.visit', 10)->where('totals.add_to_cart', 2)->where('orders.count', 1)
            ->where('sites', fn ($sites) => $sites->pluck('name')->sort()->values()->all() === ['blog.example', 'tiktok']));
    }
}
