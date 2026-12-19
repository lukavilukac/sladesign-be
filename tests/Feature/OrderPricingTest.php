<?php

namespace Tests\Feature;

use App\Mail\OrderConfirmation;
use App\Mail\OrderToAdmin;
use App\Models\Image\ProductImage\ProductImage;
use App\Models\Modifier\Modifier;
use App\Models\ModifierGroup\ModifierGroup;
use App\Models\Order\Order;
use App\Models\Order\OrderPricing;
use App\Models\Product\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
        return [[5999.99, '550 RSD', '6.549,99 RSD'], [6000, 'Besplatna', '6.000 RSD']];
    }

    #[DataProvider('shippingPrices')]
    public function test_both_mails_use_the_free_shipping_threshold(float $price, string $shipping, string $total): void
    {
        $this->order($this->product($price), 1)->assertCreated();

        foreach ([OrderConfirmation::class, OrderToAdmin::class] as $mailable) {
            Mail::assertSent($mailable, function ($mail) use ($shipping, $total) {
                $mail->assertSeeInHtml('<strong>'.$shipping.'</strong>', false);
                $mail->assertSeeInHtml('<strong>'.$total.'</strong>', false);

                return true;
            });
        }
    }

    public function test_both_mails_show_images_modifiers_line_totals_and_local_time(): void
    {
        $this->travelTo('2026-12-19 07:04:51');
        $product = $this->product(1450);
        $product->product_image->update(['thumbnail_path' => '/storage/product/thumbnails/test.jpg']);
        $modifier = $this->modifier($product, 100);
        $modifier->update(['description' => '9x9']);
        $this->order($product, 2, [$modifier->id])->assertCreated();

        foreach ([OrderConfirmation::class, OrderToAdmin::class] as $mailable) {
            Mail::assertSent($mailable, function ($mail) {
                $html = $mail->render();
                preg_match_all('/<img src="([^"]*)"/', $html, $images);
                $this->assertSame([url('/images/mail/logo.jpg'), url('/storage/product/thumbnails/test.jpg')], $images[1]);
                $this->assertStringStartsWith('http', $images[1][1]);
                $mail->assertSeeInHtml('Size: Large (9x9)');
                $mail->assertSeeInHtml('3.100 RSD');
                $mail->assertSeeInHtml('2 × 1.550 RSD');
                $mail->assertSeeInHtml('19. 12. 2026. 08:04:51');

                return true;
            });
        }
        $this->assertFileExists(public_path('images/mail/logo.jpg'));
    }

    public function test_old_orders_keep_the_delivery_they_were_made_with(): void
    {
        $product = $this->product(5400);
        $this->order($product, 1)->assertCreated();
        $order = Order::sole();
        $this->assertSame(550, $order->shipping_price);
        $order->update(['price' => 9000]);
        $this->assertSame(550, OrderPricing::shippingPrice($order->fresh()));

        // Orders from before the column was added paid 500 and were free from 5000.
        $path = ['--path' => ['database/migrations/2026_12_19_100000_add_shipping_price_to_orders_table.php']];
        $this->artisan('migrate:rollback', $path)->assertExitCode(0);
        $cheap = DB::table('orders')->insertGetId(['user_id' => $order->user_id, 'shipping_id' => $order->shipping_id,
            'order_date' => now(), 'order_status_id' => Order::PENDING, 'price' => 4999]);
        $free = DB::table('orders')->insertGetId(['user_id' => $order->user_id, 'shipping_id' => $order->shipping_id,
            'order_date' => now(), 'order_status_id' => Order::PENDING, 'price' => 5000]);
        $this->artisan('migrate', $path)->assertExitCode(0);
        $this->assertSame(500, OrderPricing::shippingPrice(Order::find($cheap)));
        $this->assertSame(0, OrderPricing::shippingPrice(Order::find($free)));
    }

    public function test_confirmation_greets_with_a_comma_and_ends_the_sentence(): void
    {
        $this->order($this->product(100), 1)->assertCreated();
        Mail::assertSent(OrderConfirmation::class, function ($mail) {
            $mail->assertSeeInHtml('Zdravo, Test Customer,</p>', false);
            $mail->assertSeeInHtml('je potvrđena.</p>', false);

            return true;
        });
    }

    public function test_mails_work_without_a_product_image(): void
    {
        $product = $this->product(100);
        $product->update(['product_image_id' => null]);
        $this->order($product, 1)->assertCreated();

        foreach ([OrderConfirmation::class, OrderToAdmin::class] as $mailable) {
            Mail::assertSent($mailable, fn ($mail) => substr_count($mail->render(), '<img') === 1);
        }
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
