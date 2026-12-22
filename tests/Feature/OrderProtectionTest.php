<?php

namespace Tests\Feature;

use App\Models\Image\ProductImage\ProductImage;
use App\Models\Order\Order;
use App\Models\Order\OrderAttempt;
use App\Models\Product\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OrderProtectionTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        config(['error-notifications.enabled' => false]);
        Mail::fake();
        $image = ProductImage::create(['path' => '/storage/test.jpg']);
        $this->product = Product::create(['name' => 'Test', 'slug' => 'test', 'description' => 'Test', 'price' => 100, 'product_image_id' => $image->id]);
    }

    private function order(array $changes = [], string $ip = '10.0.0.1', int $quantity = 1): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/api/orders/create', $changes + [
            'email_address' => 'customer@example.com', 'first_name' => 'Test', 'last_name' => 'Customer',
            'country_name' => 'Serbia', 'country_code' => '381', 'city' => 'Beograd', 'address' => 'Test 123',
            'phone_number' => '601234567', 'apartment' => null, 'price' => 100,
            'order_lines' => [['product_id' => $this->product->id, 'quantity' => $quantity, 'price' => 100, 'modifier_ids' => []]],
        ]);
    }

    public function test_one_address_can_send_five_orders_a_minute_and_twenty_an_hour(): void
    {
        for ($i = 1; $i <= 20; $i++) {
            $this->order(['email_address' => "customer$i@example.com"])->assertCreated();
            if ($i === 5) {
                $this->order(['email_address' => 'sixth@example.com'])->assertTooManyRequests();
                $this->order(['email_address' => 'neighbour@example.com'], '10.0.0.2')->assertCreated();
            }
            if ($i % 5 === 0) {
                $this->travel(61)->seconds();
            }
        }
        $this->order(['email_address' => 'last@example.com'])->assertTooManyRequests();
        // A blocked order leaves nothing behind: no order, no attempt and no email.
        $this->assertSame(21, Order::count());
        $this->assertSame(21, OrderAttempt::count());
        Mail::assertSentCount(42);

        $this->travel(1)->hours();
        $this->order(['email_address' => 'last@example.com'])->assertCreated();
    }

    public function test_one_email_gets_at_most_five_orders_an_hour_from_any_address(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->order(ip: "10.0.1.$i")->assertCreated();
        }
        $this->order(['email_address' => ' CUSTOMER@example.com '], '10.0.1.6')->assertTooManyRequests();
        $this->order(['email_address' => 'other@example.com'], '10.0.1.6')->assertCreated();
        $this->order(['email_address' => ['nested']], '10.0.1.7')->assertUnprocessable();

        $this->travel(61)->minutes();
        $this->order(ip: '10.0.1.6')->assertCreated();
    }

    public function test_the_catalog_is_not_affected_by_the_order_limit(): void
    {
        for ($i = 1; $i <= 6; $i++) {
            $response = $this->order(['email_address' => "customer$i@example.com"]);
        }
        $response->assertTooManyRequests();
        $this->getJson('/api/products')->assertOk();
    }

    public function test_an_order_with_the_hidden_field_filled_in_is_rejected_and_recorded(): void
    {
        $this->order(['subject' => 'Cheap offers'])->assertUnprocessable()->assertJsonValidationErrors('subject');
        $this->assertSame('validation_failed', OrderAttempt::sole()->status);
        $this->assertDatabaseCount('orders', 0);
        Mail::assertNothingSent();
        foreach (['', null] as $empty) {
            $this->order(['subject' => $empty])->assertCreated();
        }
    }

    #[DataProvider('quantities')]
    public function test_quantity_is_limited(int $quantity, bool $allowed): void
    {
        $response = $this->order(quantity: $quantity);
        $allowed ? $response->assertCreated() : $response->assertUnprocessable()->assertJsonValidationErrors('order_lines.0.quantity');
        $this->assertDatabaseCount('orders', $allowed ? 1 : 0);
    }

    public static function quantities(): array
    {
        return [[0, false], [8, true], [50, true], [51, false], [1000000, false]];
    }

    public function test_number_of_lines_is_limited(): void
    {
        $line = ['product_id' => $this->product->id, 'quantity' => 1, 'price' => 100, 'modifier_ids' => []];
        $this->order(['order_lines' => array_fill(0, 101, $line)])->assertUnprocessable()->assertJsonValidationErrors('order_lines');
        $this->order(['order_lines' => array_fill(0, 100, $line)])->assertCreated();
    }
}
