<?php

namespace Tests\Feature;

use App\Mail\OrderConfirmation;
use App\Models\Image\ProductImage\ProductImage;
use App\Models\Modifier\Modifier;
use App\Models\ModifierGroup\ModifierGroup;
use App\Models\Order\Order;
use App\Models\Product\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OrderPricingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['error-notifications.enabled' => false]);
        Mail::fake();
    }

    private function product(float $price): Product
    {
        $image = ProductImage::create(['path' => '/storage/test.jpg']);

        return Product::create(['name' => 'Test', 'slug' => 'test', 'description' => 'Test',
            'price' => $price, 'product_image_id' => $image->id]);
    }

    private function modifier(Product $product, float $price): Modifier
    {
        $group = ModifierGroup::create(['name' => 'Size']);
        $product->modifier_groups()->attach($group->id);

        return Modifier::create(['modifier_group_id' => $group->id, 'value' => 'Large', 'price' => $price]);
    }

    private function order(Product $product, mixed $quantity, array $modifierIds = [])
    {
        return $this->postJson('/api/orders/create', [
            'email_address' => 'customer@example.com', 'first_name' => 'Test', 'last_name' => 'Customer',
            'country_name' => 'Serbia', 'country_code' => '381', 'city' => 'Beograd', 'address' => 'Test 123',
            'phone_number' => '601234567', 'apartment' => null, 'price' => 1,
            'order_lines' => [['product_id' => $product->id, 'quantity' => $quantity, 'price' => 1, 'modifier_ids' => $modifierIds]],
        ]);
    }

    public function test_prices_come_from_the_catalog_and_not_from_the_request(): void
    {
        $product = $this->product(1000.10);
        $modifier = $this->modifier($product, 99.95);

        // The storefront sends the quantity as a string after it is changed in the cart.
        $this->order($product, '3', [$modifier->id])->assertCreated();

        $order = Order::sole();
        $this->assertEquals(3300.15, $order->price);
        $this->assertEquals(1100.05, $order->order_lines->sole()->price);
    }

    public static function shippingPrices(): array
    {
        return [[4999.99, 500, 5499.99], [5000, 0, 5000]];
    }

    #[DataProvider('shippingPrices')]
    public function test_confirmation_mail_uses_the_free_shipping_threshold(float $price, int $shipping, float $total): void
    {
        $this->order($this->product($price), 1)->assertCreated();

        Mail::assertSent(OrderConfirmation::class, function (OrderConfirmation $mail) use ($shipping, $total) {
            $mail->assertSeeInHtml('<strong>'.$shipping.' RSD</strong>', false);
            $mail->assertSeeInHtml('<strong>'.$total.' RSD</strong>', false);

            return true;
        });
    }

    public function test_quantity_must_be_positive(): void
    {
        $product = $this->product(100);
        foreach ([0, -1] as $quantity) {
            $this->order($product, $quantity)->assertUnprocessable()->assertJsonValidationErrors('order_lines.0.quantity');
        }
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_exactly_one_modifier_from_each_product_group_is_required(): void
    {
        $product = $this->product(100);
        $own = $this->modifier($product, 10);
        $second = Modifier::create(['modifier_group_id' => $own->modifier_group_id, 'value' => 'Small', 'price' => 5]);
        $foreignGroup = ModifierGroup::create(['name' => 'Other']);
        $foreign = Modifier::create(['modifier_group_id' => $foreignGroup->id, 'value' => 'Other', 'price' => 0]);

        foreach ([[], [$foreign->id], [$own->id, $second->id], [$own->id, $own->id]] as $modifierIds) {
            $this->order($product, 1, $modifierIds)->assertUnprocessable()
                ->assertJsonValidationErrors('order_lines.0.modifier_ids');
        }
        $this->assertDatabaseCount('orders', 0);
        $this->order($product, 1, [$own->id])->assertCreated();
    }
}
