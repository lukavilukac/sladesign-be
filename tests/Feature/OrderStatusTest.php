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

class OrderStatusTest extends TestCase
{
    use RefreshDatabase;

    private Order $order;

    protected function setUp(): void
    {
        parent::setUp();
        config(['error-notifications.enabled' => false]);
        Mail::fake();
        $this->order = Order::create(['user_id' => User::factory()->create()->id, 'order_date' => now(),
            'order_status_id' => Order::IN_PROGRESS, 'price' => 1700, 'shipping_price' => 550]);
        $this->actingAs(User::factory()->admin()->create());
    }

    private function change(int $status, mixed $reason = null)
    {
        return $this->patch('/admin/orders/update-status/'.$this->order->id, ['order_status_id' => $status, 'cancellation_reason' => $reason]);
    }

    private function assertOrder(int $status, ?string $reason): void
    {
        $order = $this->order->fresh();
        $this->assertEquals($status, $order->order_status_id);
        $this->assertSame($reason, $order->cancellation_reason);
    }

    public function test_the_board_shows_the_statuses_in_their_order(): void
    {
        $board = $this->getJson('/admin/orders/all')->assertOk()->json('json');

        $this->assertSame(['Pending', 'In Progress', 'Sent', 'Paid', 'Cancellation requested', 'Canceled', 'Failed'],
            array_map(fn ($id) => $board['columns'][$id]['title'], $board['columnOrder']));
        $this->assertSame([(string) $this->order->id], $board['columns'][Order::IN_PROGRESS]['orderIds']);
    }

    public static function wrongReasons(): array
    {
        return [[null], [''], ['   '], [['Pogrešna boja']], [str_repeat('š', 501)]];
    }

    #[DataProvider('wrongReasons')]
    public function test_a_cancellation_request_needs_a_reason(mixed $reason): void
    {
        $this->change(Order::CANCELLATION_REQUESTED, $reason)->assertSessionHasErrors('cancellation_reason');

        $this->assertOrder(Order::IN_PROGRESS, null);
        $this->assertSame(1, Activity::where('event', 'change_failed')->count());
    }

    public function test_the_reason_stays_when_the_order_is_canceled(): void
    {
        $this->change(Order::CANCELLATION_REQUESTED, ' Pogrešna boja ')->assertSessionHasNoErrors();
        $this->assertOrder(Order::CANCELLATION_REQUESTED, 'Pogrešna boja');
        $changes = Activity::where('event', 'order.updated')->sole()->attribute_changes;
        $this->assertEquals(['order_status_id' => Order::IN_PROGRESS, 'cancellation_reason' => null], $changes['old']);
        $this->assertEquals(['order_status_id' => Order::CANCELLATION_REQUESTED, 'cancellation_reason' => 'Pogrešna boja'], $changes['attributes']);

        $this->change(Order::CANCELLATION_REQUESTED, str_repeat('š', 500))->assertSessionHasNoErrors(); // Corrected
        $this->change(Order::CANCELED)->assertSessionHasNoErrors();
        $this->assertOrder(Order::CANCELED, str_repeat('š', 500));

        $this->get('/admin/orders/'.$this->order->id)->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('order.cancellation_reason', str_repeat('š', 500)));
        Mail::assertNothingSent();
    }

    public function test_an_order_that_goes_on_has_the_reason_only_in_the_history(): void
    {
        $this->change(Order::CANCELLATION_REQUESTED, 'Predugo čeka');
        $this->change(Order::SENT)->assertSessionHasNoErrors();

        $this->assertOrder(Order::SENT, null);
        $this->assertSame('Predugo čeka', Activity::where('event', 'order.updated')->latest('id')->first()->attribute_changes['old']['cancellation_reason']);
    }

    public function test_only_a_cancellation_request_saves_a_reason(): void
    {
        foreach ([Order::CANCELED, Order::PAID, Order::FAILED] as $status) {
            $this->change($status, 'Pogrešna boja')->assertSessionHasNoErrors();
            $this->assertOrder($status, null);
        }
    }

    public function test_the_admin_stays_on_the_same_page(): void
    {
        foreach (['/admin/orders', '/admin/table-orders', '/admin/orders/'.$this->order->id] as $page) {
            $this->from($page);
            $this->change(Order::PAID)->assertRedirect($page)->assertSessionHas('message', "Order {$this->order->order_number} updated!");
        }
    }

    public function test_only_an_admin_can_change_the_status(): void
    {
        $this->actingAs(User::factory()->create());
        $this->change(Order::CANCELLATION_REQUESTED, 'Pogrešna boja')->assertRedirect('/login');

        $this->assertOrder(Order::IN_PROGRESS, null);
    }
}
