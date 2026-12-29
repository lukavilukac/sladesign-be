<?php

namespace Tests\Feature;

use App\Mail\OrderShipped;
use App\Models\Image\ProductImage\ProductImage;
use App\Models\Order\Order;
use App\Models\Product\Product;
use App\Models\Shipping\Shipping;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class OrderTrackingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['error-notifications.enabled' => false]);
        Mail::fake();
        $this->actingAs(User::factory()->admin()->create());
    }

    private function order(array $attributes = []): Order
    {
        $customer = User::factory()->create(['email' => 'kupac@example.invalid', 'first_name' => 'Ana', 'last_name' => 'Anić',
            'address' => 'Stara 1', 'apartment' => '', 'city' => 'Niš']);
        $shipping = Shipping::create(['country' => 'Serbia', 'city' => 'Beograd', 'address' => 'Nova 5', 'apartment' => 'stan 3',
            'postal_code' => '11000', 'phone_number' => '381601234567']);
        $image = ProductImage::create(['path' => '/storage/test.jpg']);
        $product = Product::create(['name' => 'Mašna', 'slug' => 'masna', 'description' => 'Test', 'price' => 1700, 'product_image_id' => $image->id]);
        $order = Order::create($attributes + ['user_id' => $customer->id, 'shipping_id' => $shipping->id, 'order_date' => now(),
            'order_status_id' => Order::PENDING, 'price' => 1700, 'shipping_price' => 550]);
        $order->order_lines()->create(['product_id' => $product->id, 'quantity' => 1, 'price' => 1700]);

        return $order;
    }

    private function saveNumber(Order $order, mixed $number)
    {
        return $this->patch('/admin/orders/'.$order->id.'/tracking-number', ['tracking_number' => $number]);
    }

    public function test_saving_a_number_marks_the_order_sent_and_emails_the_customer(): void
    {
        $order = $this->order();
        $this->saveNumber($order, ' pe 123456789-rs ')->assertRedirect('/admin/orders/'.$order->id)->assertSessionHasNoErrors()
            ->assertSessionHas('message', 'Tracking number emailed to the customer!');

        $this->assertSame('PE123456789RS', $order->fresh()->tracking_number);
        $this->assertEquals(Order::SENT, $order->fresh()->order_status_id);
        Mail::assertSentCount(1);
        Mail::assertSent(OrderShipped::class, function (OrderShipped $mail) {
            $mail->assertTo('kupac@example.invalid');
            $mail->assertHasSubject('Porudžbina je poslata: SlaDesign');
            $mail->assertSeeInOrderInHtml(['Ana Anić', 'PE123456789RS', 'Kako da pratite pošiljku', 'Nova 5, stan 3, 11000 Beograd', '2.250 RSD', 'Mašna']);
            $mail->assertSeeInHtml('<a href="https://www.posta.rs/lat/alati/pracenje-posiljke.aspx"', false);

            return true;
        });
        $change = Activity::where('event', 'order.updated')->sole();
        $this->assertSame('PE123456789RS', $change->attribute_changes['attributes']['tracking_number']);
        $this->assertNull($change->attribute_changes['old']['tracking_number']);
        $this->assertSame(1, Activity::where('event', 'mail_sent')->where('order_id', $order->id)->count());
        $history = $this->getJson('/admin/orders/'.$order->id.'/history')->assertOk()->assertJsonPath('data.0.properties.mail', 'OrderShipped');
        $this->assertSame(['mail_sent', 'mail_sending', 'order.updated'], array_slice(array_column($history->json('data'), 'event'), 0, 3));
        $this->assertNotContains('change_requested', array_column($history->json('data'), 'event'));
        $this->get('/admin/orders/'.$order->id)->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('order.tracking_number', 'PE123456789RS'));
    }

    public function test_a_corrected_or_repeated_number_is_emailed_again_and_a_later_status_is_kept(): void
    {
        $order = $this->order(['order_status_id' => Order::PAID]);
        foreach (['PE123456789RS', 'PE987654321RS', 'PE987654321RS'] as $number) {
            $this->saveNumber($order, $number)->assertSessionHasNoErrors();
        }

        $this->assertSame('PE987654321RS', $order->fresh()->tracking_number);
        $this->assertEquals(Order::PAID, $order->fresh()->order_status_id);
        $this->assertSame(['PE123456789RS', 'PE987654321RS', 'PE987654321RS'],
            Mail::sent(OrderShipped::class)->map(fn ($mail) => $mail->order->tracking_number)->all());
    }

    public function test_removing_the_number_sends_nothing(): void
    {
        $order = $this->order(['tracking_number' => 'PE123456789RS', 'order_status_id' => Order::SENT]);
        $this->saveNumber($order, '')->assertSessionHasNoErrors()->assertSessionHas('message', 'Tracking number removed!');

        $this->assertNull($order->fresh()->tracking_number);
        $this->assertEquals(Order::SENT, $order->fresh()->order_status_id);
        Mail::assertNothingSent();
    }

    public static function wrongNumbers(): array
    {
        return [['PE12345678RS'], ['PE1234567890RS'], ['123456789'], ['PE123456789SR'], ['ПЕ123456789РС'], ['---'], [['PE123456789RS']]];
    }

    #[DataProvider('wrongNumbers')]
    public function test_a_wrong_number_changes_and_sends_nothing(mixed $number): void
    {
        $order = $this->order(['tracking_number' => 'PE111111111RS']);
        $this->saveNumber($order, $number)->assertSessionHasErrors('tracking_number');

        $this->assertSame('PE111111111RS', $order->fresh()->tracking_number);
        $this->assertEquals(Order::PENDING, $order->fresh()->order_status_id);
        Mail::assertNothingSent();
    }

    public function test_a_pickup_order_gets_no_tracking_number(): void
    {
        $order = $this->order(['delivery_method' => Order::PICKUP, 'shipping_id' => null]);
        $this->saveNumber($order, 'PE123456789RS')->assertSessionHasErrors('tracking_number');

        $this->assertNull($order->fresh()->tracking_number);
        Mail::assertNothingSent();
    }

    public function test_an_old_order_without_a_shipping_record_uses_the_customers_address(): void
    {
        $this->saveNumber($this->order(['shipping_id' => null]), 'PE123456789RS')->assertSessionHasNoErrors();

        Mail::assertSent(OrderShipped::class, function (OrderShipped $mail) {
            $mail->assertSeeInHtml('Stara 1, Niš');

            return true;
        });
    }

    public function test_the_number_stays_saved_and_the_admin_is_told_when_the_email_fails(): void
    {
        $order = $this->order();
        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('SMTP failure'));
        $this->saveNumber($order, 'PE123456789RS')->assertRedirect('/admin/orders/'.$order->id)
            ->assertSessionHas('error', 'The number is saved, but the email was not sent. Try again.')->assertSessionMissing('message');

        $this->assertSame('PE123456789RS', $order->fresh()->tracking_number);
        $this->assertSame(1, Activity::where('event', 'mail_failed')->count());
        $this->assertSame(0, Activity::where('event', 'mail_sent')->count());
        $this->assertSame(0, Activity::where('event', 'change_failed')->count());
    }

    public function test_only_an_admin_can_save_a_number(): void
    {
        $order = $this->order();
        $this->actingAs(User::factory()->create());
        $this->saveNumber($order, 'PE123456789RS')->assertRedirect('/login');
        auth()->logout();
        $this->saveNumber($order, 'PE123456789RS')->assertRedirect('/login');

        $this->assertNull($order->fresh()->tracking_number);
        Mail::assertNothingSent();
    }

    public function test_saving_from_the_order_list_returns_to_the_list(): void
    {
        $this->from('/admin/orders');
        $this->saveNumber($this->order(), 'PE123456789RS')->assertSessionHasNoErrors()->assertRedirect('/admin/orders');
    }
}
