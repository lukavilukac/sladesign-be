<?php

namespace Tests\Feature;

use App\Models\Order\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class OrderDueDateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['error-notifications.enabled' => false]);
        Mail::fake();
        $this->actingAs(User::factory()->admin()->create());
    }

    private function order(string $method = Order::DELIVERY): Order
    {
        return Order::create(['user_id' => User::factory()->create()->id, 'order_date' => now(), 'order_status_id' => Order::PENDING,
            'price' => 1700, 'delivery_method' => $method]);
    }

    #[DataProvider('methods')]
    public function test_the_admin_enters_changes_and_removes_the_date(string $method): void
    {
        $order = $this->order($method);
        $url = '/admin/orders/'.$order->id;
        $this->get($url)->assertInertia(fn (Assert $page) => $page->where('order.due_date', null));

        foreach (['2027-01-05', '2020-02-29', null] as $date) {
            $this->from('/admin/orders')->patch($url.'/due-date', ['due_date' => $date])
                ->assertRedirect('/admin/orders')->assertSessionHasNoErrors()
                ->assertSessionHas('message', $date ? 'Due date saved!' : 'Due date removed!');
            $this->assertSame($date, $order->fresh()->due_date);
            $this->get($url)->assertInertia(fn (Assert $page) => $page->where('order.due_date', $date));
            $this->getJson('/admin/orders/all')->assertJsonPath("json.orders.$order->id.due_date", $date);
        }

        $this->assertEquals(Order::PENDING, $order->fresh()->order_status_id);
        $change = Activity::where('event', 'order.updated')->oldest('id')->first();
        $this->assertSame('2027-01-05', $change->attribute_changes['attributes']['due_date']);
        Mail::assertNothingSent();
    }

    public static function methods(): array
    {
        return [[Order::DELIVERY], [Order::PICKUP]];
    }

    public function test_the_order_that_is_due_first_is_at_the_top_and_those_without_a_date_are_last(): void
    {
        $id = function (int $daysAgo, ?string $due, int $status = Order::PENDING) {
            $order = $this->order();
            $order->update(['order_date' => now()->subDays($daysAgo), 'due_date' => $due, 'order_status_id' => $status]);

            return $order->id;
        };
        $new = $id(1, null);
        $old = $id(5, null);
        $late = $id(1, '2027-02-01');
        $sent = $id(3, '2027-01-20', Order::SENT);
        $first = $id(2, '2027-01-05');
        $sameDayOlder = $id(4, '2027-02-01');
        $this->order()->update(['order_date' => now()->subDays(60), 'due_date' => '2027-01-01']); // The filter is still by the order date

        $json = $this->getJson('/admin/orders/all')->assertOk()->json('json');
        $this->assertSame([$first, $sent, $sameDayOlder, $late, $old, $new], $json['orderIds']);
        $this->assertSame(array_map('strval', [$first, $sameDayOlder, $late, $old, $new]), $json['columns'][Order::PENDING]['orderIds']);
    }

    public function test_wrong_dates_are_rejected(): void
    {
        $order = $this->order();
        foreach ([['due_date' => 'tomorrow'], ['due_date' => '2027-02-30'], ['due_date' => ['2027-01-05']], []] as $data) {
            $this->patch('/admin/orders/'.$order->id.'/due-date', $data)->assertSessionHasErrors('due_date');
        }
        $this->assertNull($order->fresh()->due_date);
    }

    public function test_only_an_admin_can_enter_the_date(): void
    {
        $order = $this->order();
        $this->actingAs(User::factory()->create())->patch('/admin/orders/'.$order->id.'/due-date', ['due_date' => '2027-01-05'])->assertRedirect('/login');
        $this->assertNull($order->fresh()->due_date);
    }
}
