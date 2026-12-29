<?php

namespace Tests\Feature;

use App\Models\Order\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OrderPeriodTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-07-15 22:30:00'); // In Belgrade already 16 July
        $this->customer = User::factory()->create();
        $this->actingAs(User::factory()->admin()->create());
    }

    private function order(string $utc): int
    {
        return Order::create(['user_id' => $this->customer->id, 'order_date' => $utc, 'order_status_id' => Order::PENDING, 'price' => 100])->id;
    }

    private function assertShown(array $ids, string $query = ''): void
    {
        $json = $this->getJson('/admin/orders/all'.$query)->assertOk()->json('json');
        $this->assertEqualsCanonicalizing($ids, array_keys($json['orders']));
        $this->assertSame(array_map('strval', $ids), $json['columns'][Order::PENDING]['orderIds']);
        $this->assertCount(7, $json['columnOrder']);
    }

    public function test_the_orders_of_the_last_45_days_are_shown_without_a_choice(): void
    {
        $this->order('2026-06-01 21:59:59'); // The last second of 1 June in Belgrade
        $first = $this->order('2026-06-01 22:00:00');
        $last = $this->order('2026-07-15 22:29:00');

        $this->assertShown([$first, $last]);
        foreach (['/admin/orders', '/admin/table-orders'] as $page) {
            $this->get($page)->assertInertia(fn (Assert $props) => $props->where('from', '2026-06-02')->where('to', '2026-07-16')->where('today', '2026-07-16'));
        }
    }

    public function test_both_chosen_days_are_included(): void
    {
        $this->order('2026-05-09 21:59:59');
        $first = $this->order('2026-05-09 22:00:00');
        $last = $this->order('2026-05-12 21:59:59');
        $this->order('2026-05-12 22:00:00');

        $this->assertShown([$first, $last], '?from=2026-05-10&to=2026-05-12');
        $this->assertShown([$first], '?from=2026-05-10&to=2026-05-10');
        $this->assertShown([], '?from=2026-04-01&to=2026-04-30');
    }

    public function test_the_table_gets_the_chosen_statuses(): void
    {
        foreach ([
            '' => [Order::PENDING, Order::IN_PROGRESS, Order::CANCELLATION_REQUESTED, Order::FAILED],
            '?from=2026-05-10' => [Order::PENDING, Order::IN_PROGRESS, Order::CANCELLATION_REQUESTED, Order::FAILED],
            '?status=&status[]=6' => [Order::CANCELLATION_REQUESTED],
            '?status[]=3&status[]=4&to=2026-05-10' => [Order::SENT, Order::PAID],
            '?status=' => [1, 2, 3, 4, 5, 6, 7],
        ] as $query => $statuses) {
            $this->get('/admin/table-orders'.$query)->assertInertia(fn (Assert $props) => $props->where('statuses', $statuses));
        }
        $this->get('/admin/table-orders?status=paid')->assertSessionHasErrors('status');
        foreach (['?status[]=99', '?status[]=paid', '?status[][]=1'] as $query) {
            $this->get('/admin/table-orders'.$query)->assertSessionHasErrors('status.0');
        }
    }

    public function test_incomplete_and_wrong_periods(): void
    {
        foreach ([
            '?from=2026-05-10' => ['2026-05-10', '2026-07-16'],
            '?to=2026-05-10' => ['2026-03-27', '2026-05-10'],
            '?from=&to=' => ['2026-06-02', '2026-07-16'],
            '?from=2026-05-10&to=2027-01-01' => ['2026-05-10', '2026-07-16'],
            '?from=2026-05-10&to=2026-05-01' => ['2026-05-01', '2026-05-01'],
        ] as $query => [$from, $to]) {
            $this->get('/admin/orders'.$query)->assertInertia(fn (Assert $props) => $props->where('from', $from)->where('to', $to));
        }
        $this->getJson('/admin/orders/all?from=yesterday')->assertJsonValidationErrors('from');
        $this->getJson('/admin/orders/all?to[]=2026-05-10')->assertJsonValidationErrors('to');
    }
}
