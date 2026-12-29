<?php

namespace Tests\Feature;

use App\Mail\OrderReadyForPickup;
use App\Models\Image\ProductImage\ProductImage;
use App\Models\Order\Order;
use App\Models\Product\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class OrderPickupReadyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['error-notifications.enabled' => false]);
        Mail::fake();
        $this->travelTo('2026-12-22 23:30:00'); // UTC. In Serbia it is already 23 December.
        $this->actingAs(User::factory()->admin()->create());
    }

    private function order(array $attributes = []): Order
    {
        $customer = User::factory()->create(['email' => 'kupac@example.invalid', 'first_name' => 'Ana', 'last_name' => 'Anić']);
        $image = ProductImage::create(['path' => '/storage/test.jpg']);
        $product = Product::create(['name' => 'Mašna', 'slug' => 'masna', 'description' => 'Test', 'price' => 1700, 'product_image_id' => $image->id]);
        $order = Order::create($attributes + ['user_id' => $customer->id, 'shipping_id' => null, 'order_date' => now(),
            'order_status_id' => Order::PENDING, 'price' => 1700, 'shipping_price' => 0, 'delivery_method' => Order::PICKUP]);
        $order->order_lines()->create(['product_id' => $product->id, 'quantity' => 1, 'price' => 1700]);

        return $order;
    }

    private function saveTime(Order $order, mixed $time, mixed $until = '19:00')
    {
        return $this->patch('/admin/orders/'.$order->id.'/pickup-ready', ['pickup_ready_at' => $time, 'pickup_ready_until' => $until]);
    }

    public function test_saving_a_time_emails_it_to_the_customer_as_entered(): void
    {
        $order = $this->order();
        $this->saveTime($order, '2026-12-25T17:05')->assertRedirect('/admin/orders/'.$order->id)->assertSessionHasNoErrors()
            ->assertSessionHas('message', 'Pickup time emailed to the customer!');

        $this->assertSame('2026-12-25 17:05:00', $order->fresh()->pickup_ready_at);
        $this->assertSame('19:00:00', $order->fresh()->pickup_ready_until);
        $this->assertEquals(Order::PENDING, $order->fresh()->order_status_id);
        Mail::assertSentCount(1);
        Mail::assertSent(OrderReadyForPickup::class, function (OrderReadyForPickup $mail) {
            $mail->assertTo('kupac@example.invalid');
            $mail->assertHasSubject('Preuzimanje porudžbine: SlaDesign');
            $mail->assertSeeInOrderInHtml(['Ana Anić', 'petak, 25.12.2026. od 17:05 do 19:00', 'Jovana Cvijića 39, Novi Sad', '1.700 RSD', 'Mašna']);

            return true;
        });
        $change = Activity::where('event', 'order.updated')->sole();
        $this->assertSame('2026-12-25 17:05:00', $change->attribute_changes['attributes']['pickup_ready_at']);
        $this->assertSame(1, Activity::where('event', 'mail_sent')->where('order_id', $order->id)->count());
        $this->get('/admin/orders/'.$order->id)->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('order.pickup_ready_at', '2026-12-25 17:05:00'));
    }

    public function test_a_changed_or_repeated_time_is_emailed_again_even_after_it_has_passed(): void
    {
        $order = $this->order();
        $this->saveTime($order, '2026-12-23T10:00')->assertSessionHasNoErrors(); // Today in Serbia
        $this->saveTime($order, '2026-12-24T12:00')->assertSessionHasNoErrors();
        $this->travelTo('2026-12-28 12:00:00');
        $this->saveTime($order, '2026-12-24T12:00')->assertSessionHasNoErrors();

        Mail::assertSent(OrderReadyForPickup::class, 3);
        $this->assertSame('2026-12-24 12:00:00', $order->fresh()->pickup_ready_at);
    }

    public function test_removing_the_time_sends_nothing(): void
    {
        $order = $this->order(['pickup_ready_at' => '2026-12-24 12:00:00', 'pickup_ready_until' => '15:00:00']);
        $this->saveTime($order, '', '')->assertSessionHasNoErrors()->assertSessionHas('message', 'Pickup time removed!');

        $this->assertNull($order->fresh()->pickup_ready_at);
        $this->assertNull($order->fresh()->pickup_ready_until);
        Mail::assertNothingSent();
    }

    public static function wrongTimes(): array
    {
        return [['2026-12-22T10:00'], ['2026-12-25'], ['2026-02-30T10:00'], ['sutra'], [['2026-12-25T10:00']]];
    }

    #[DataProvider('wrongTimes')]
    public function test_a_wrong_or_past_time_changes_and_sends_nothing(mixed $time): void
    {
        $order = $this->order(['pickup_ready_at' => '2026-12-24 12:00:00', 'pickup_ready_until' => '15:00:00']);
        $this->saveTime($order, $time)->assertSessionHasErrors('pickup_ready_at');

        $this->assertSame('2026-12-24 12:00:00', $order->fresh()->pickup_ready_at);
        Mail::assertNothingSent();
    }

    public static function wrongEnds(): array
    {
        return [[''], [null], ['17:00'], ['16:30'], ['25:00'], ['uveče'], [['19:00']]];
    }

    #[DataProvider('wrongEnds')]
    public function test_the_end_is_required_and_must_be_after_the_start(mixed $until): void
    {
        $order = $this->order();
        $this->saveTime($order, '2026-12-25T17:00', $until)->assertSessionHasErrors('pickup_ready_until');

        $this->assertNull($order->fresh()->pickup_ready_at);
        Mail::assertNothingSent();
    }

    public function test_an_order_that_is_delivered_gets_no_pickup_time(): void
    {
        $order = $this->order(['delivery_method' => Order::DELIVERY]);
        $this->saveTime($order, '2026-12-25T17:00')->assertSessionHasErrors('pickup_ready_at');

        $this->assertNull($order->fresh()->pickup_ready_at);
        Mail::assertNothingSent();
    }

    public function test_the_time_stays_saved_and_the_admin_is_told_when_the_email_fails(): void
    {
        $order = $this->order();
        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('SMTP failure'));
        $this->saveTime($order, '2026-12-25T17:00')
            ->assertSessionHas('error', 'The time is saved, but the email was not sent. Try again.')->assertSessionMissing('message');

        $this->assertSame('2026-12-25 17:00:00', $order->fresh()->pickup_ready_at);
    }

    public function test_only_an_admin_can_save_a_time(): void
    {
        $order = $this->order();
        $this->actingAs(User::factory()->create());
        $this->saveTime($order, '2026-12-25T17:00')->assertRedirect('/login');

        $this->assertNull($order->fresh()->pickup_ready_at);
        Mail::assertNothingSent();
    }

    public function test_saving_from_the_order_list_returns_to_the_list(): void
    {
        $this->from('/admin/orders');
        $this->saveTime($this->order(), '2026-12-25T17:00')->assertSessionHasNoErrors()->assertRedirect('/admin/orders');
    }
}
