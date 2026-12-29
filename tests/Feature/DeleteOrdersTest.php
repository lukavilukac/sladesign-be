<?php

namespace Tests\Feature;

use App\Models\Image\ProductImage\ProductImage;
use App\Models\Modifier\Modifier;
use App\Models\ModifierGroup\ModifierGroup;
use App\Models\Order\Order;
use App\Models\Product\Product;
use App\Models\Shipping\Shipping;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class DeleteOrdersTest extends TestCase
{
    use RefreshDatabase;

    private const DELETED = ['modifier_order_line', 'order_lines', 'orders', 'shippings', 'order_attempts'];

    protected function setUp(): void
    {
        parent::setUp();
        $customer = User::factory()->create();
        $image = ProductImage::create(['path' => '/storage/test.jpg']);
        $product = Product::create(['name' => 'Mašna', 'slug' => 'masna', 'description' => 'Test', 'price' => 1700, 'product_image_id' => $image->id]);
        $group = ModifierGroup::create(['name' => 'Boja']);
        $modifier = Modifier::create(['modifier_group_id' => $group->id, 'value' => 'Crvena', 'price' => 50]);
        $shipping = Shipping::create(['city' => 'Beograd', 'address' => 'Ulica 1', 'country' => 'Serbia', 'phone_number' => '1', 'apartment' => '']);
        $visitor = DB::table('visitors')->insertGetId(['uuid' => (string) Str::uuid(), 'created_at' => now()]);
        foreach ([$shipping->id, null] as $shippingId) {
            $order = Order::create(['user_id' => $customer->id, 'shipping_id' => $shippingId, 'order_date' => now(),
                'order_status_id' => Order::PENDING, 'price' => 1750, 'shipping_price' => 0]);
            $order->order_lines()->create(['product_id' => $product->id, 'quantity' => 1, 'price' => 1750])->modifiers()->attach($modifier->id);
            DB::table('visitor_events')->insert(['visitor_id' => $visitor, 'event' => 'order', 'order_id' => $order->id]);
        }
        DB::table('visitor_events')->insert(['visitor_id' => $visitor, 'event' => 'visit']);
        // An attempt that was rejected has no order, but it holds what the customer entered.
        DB::table('order_attempts')->insert(['id' => (string) Str::uuid(), 'status' => 'validation_failed', 'payload' => '{}']);
        DB::table('activity_log')->insert(['log_name' => 'other', 'description' => 'Something else']);
    }

    /** @return array<string, int> */
    private function counts(): array
    {
        $tables = array_diff(Schema::getTableListing(schemaQualified: false), ['sqlite_sequence']);

        return collect($tables)->mapWithKeys(fn ($table) => [$table => DB::table($table)->count()])->all();
    }

    public function test_nothing_is_deleted_without_execute(): void
    {
        $before = $this->counts();
        foreach (self::DELETED as $table) {
            $this->assertGreaterThan(0, $before[$table], $table);
        }

        $this->artisan('orders:delete-all')->expectsOutputToContain('Dry run: nothing was deleted.')->assertSuccessful();
        $this->artisan('orders:delete-all --dry-run')->expectsOutputToContain('Dry run: nothing was deleted.')->assertSuccessful();
        $this->artisan('orders:delete-all --dry-run --execute')->assertFailed();

        $this->assertSame($before, $this->counts());
    }

    public function test_execute_deletes_everything_about_orders_and_nothing_else(): void
    {
        $before = $this->counts();
        $this->artisan('orders:delete-all --execute')->expectsOutputToContain('permanently deleted')->assertSuccessful();

        $expected = array_merge($before, array_fill_keys(self::DELETED, 0), ['visitor_events' => 1, 'activity_log' => 1]);
        $this->assertSame($expected, $this->counts());
        $this->assertDatabaseHas('visitor_events', ['event' => 'visit']);
        $this->assertDatabaseHas('activity_log', ['log_name' => 'other']);

        $this->artisan('orders:delete-all --execute')->assertSuccessful(); // Nothing left is not an error
    }
}
