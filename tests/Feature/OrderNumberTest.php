<?php

namespace Tests\Feature;

use App\Mail\OrderConfirmation;
use App\Mail\OrderToAdmin;
use App\Models\Image\ProductImage\ProductImage;
use App\Models\Order\Order;
use App\Models\Order\OrderAttempt;
use App\Models\Product\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OrderNumberTest extends TestCase
{
    use RefreshDatabase;

    private const NUMBER = '/^(?=.*[A-Z])[BCDFGHJKMNPQRSTVWXYZ2-9]{5}$/';

    private Product $product;

    private string $checkoutId;

    protected function setUp(): void
    {
        parent::setUp();
        config(['error-notifications.enabled' => false]);
        Mail::fake();
        $image = ProductImage::create(['path' => '/storage/test.jpg']);
        $this->product = Product::create(['name' => 'Test', 'slug' => 'test', 'description' => 'Test', 'price' => 100, 'product_image_id' => $image->id]);
        $this->checkoutId = (string) Str::uuid();
    }

    private function order(array $changes = []): TestResponse
    {
        return $this->postJson('/api/orders/create', $changes + [
            'checkout_id' => $this->checkoutId,
            'email_address' => 'customer@example.com', 'first_name' => 'Test', 'last_name' => 'Customer',
            'country_name' => 'Serbia', 'country_code' => '381', 'city' => 'Beograd', 'address' => 'Test 123',
            'phone_number' => '601234567', 'apartment' => null, 'price' => 100,
            'order_lines' => [['product_id' => $this->product->id, 'quantity' => 1, 'price' => 100, 'modifier_ids' => []]],
        ]);
    }

    public function test_numbers_are_readable_and_different(): void
    {
        $numbers = array_map(fn () => Order::newOrderNumber(), range(1, 500));
        foreach ($numbers as $number) {
            $this->assertMatchesRegularExpression(self::NUMBER, $number);
        }
        $this->assertGreaterThan(495, count(array_unique($numbers)));
    }

    public function test_the_shop_and_both_mails_get_the_number_and_not_the_id(): void
    {
        DB::table('sqlite_sequence')->updateOrInsert(['name' => 'orders'], ['seq' => 98765]);
        $number = $this->order()->assertCreated()->json('order_number');

        $order = Order::sole();
        $this->assertSame(98766, $order->id);
        $this->assertSame($order->order_number, $number);
        $this->assertMatchesRegularExpression(self::NUMBER, $number);
        Mail::assertSent(OrderConfirmation::class, function ($mail) use ($number) {
            $mail->assertSeeInHtml($number);
            $mail->assertDontSeeInHtml('98766');

            return true;
        });
        Mail::assertSent(OrderToAdmin::class, function ($mail) use ($number) {
            $mail->assertSeeInHtml("Pogledaj porudžbinu $number</a>", false);
            $mail->assertSeeInHtml('/admin/orders/98766"', false);
            $mail->assertDontSeeInHtml('#98766');

            return true;
        });

        $order->update(['order_status_id' => Order::DONE]);
        $this->assertSame($number, $order->fresh()->order_number);
    }

    public function test_a_repeated_order_returns_the_saved_one_without_new_mails(): void
    {
        $number = $this->order()->assertStatus(201)->json('order_number');
        $this->order()->assertStatus(200)->assertExactJson(['order_number' => $number]);

        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('order_lines', 1);
        Mail::assertSentCount(2);
        $duplicate = OrderAttempt::where('status', 'duplicate')->sole();
        $this->assertSame(Order::sole()->id, $duplicate->order_id);

        $this->actingAs(User::factory()->admin()->create());
        $this->get('/admin/order-attempts?status=duplicate')->assertInertia(fn (Assert $page) => $page
            ->has('attempts.data', 1)->where('attempts.data.0.order.order_number', $number));
        $this->get("/admin/order-attempts/$duplicate->id")->assertInertia(fn (Assert $page) => $page
            ->where('attempt.order.order_number', $number));
    }

    public function test_a_changed_order_or_a_new_checkout_is_a_new_order(): void
    {
        $this->order()->assertCreated();
        $this->order(['address' => 'Druga 5'])->assertCreated();
        $this->order(['checkout_id' => (string) Str::uuid()])->assertCreated();
        // A client without the checkout ID works as before.
        $this->order(['checkout_id' => null])->assertCreated();
        $this->order(['checkout_id' => null])->assertCreated();

        $this->assertSame(5, Order::distinct()->count('order_number'));
    }

    public function test_a_failed_order_can_be_sent_again_with_the_same_checkout_id(): void
    {
        $fail = true;
        Order::created(function () use (&$fail) {
            if ($fail) {
                throw new \RuntimeException('Forced failure');
            }
        });
        $this->order()->assertStatus(500);
        $fail = false;
        $this->order()->assertCreated();
        $this->assertDatabaseCount('orders', 1);
    }

    public function test_the_admin_sees_the_number(): void
    {
        $number = $this->order()->json('order_number');
        $order = Order::sole();
        $this->actingAs(User::factory()->admin()->create());

        $this->getJson('/admin/orders/all')->assertJsonPath("json.orders.$order->id.order_number", $number);
        $this->patch("/admin/orders/update-status/$order->id", ['order_status_id' => Order::SENT])
            ->assertSessionHas('message', "Order $number updated!");
    }
}
