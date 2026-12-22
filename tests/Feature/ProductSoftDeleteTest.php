<?php

namespace Tests\Feature;

use App\Mail\OrderShipped;
use App\Models\Category\Category;
use App\Models\Image\CategoryImage\CategoryImage;
use App\Models\Image\ProductImage\ProductImage;
use App\Models\Order\Order;
use App\Models\Product\Product;
use App\Models\Product\ProductTranslation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProductSoftDeleteTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        config(['error-notifications.enabled' => false]);
        Mail::fake();
        $this->actingAs(User::factory()->admin()->create());

        $image = ProductImage::create(['path' => '/storage/product/a.jpg', 'title' => 'a.jpg']);
        $category = Category::create(['name' => 'Trake', 'slug' => 'trake', 'description' => 'Opis',
            'category_image_id' => CategoryImage::create(['path' => '/storage/category/a.jpg'])->id]);
        $this->product = Product::create(['name' => 'Mašna', 'slug' => 'masna', 'description' => 'Opis', 'price' => 1700, 'product_image_id' => $image->id]);
        $this->product->categories()->attach($category);
        $this->product->product_images()->attach($image);
        ProductTranslation::create(['product_id' => $this->product->id, 'locale' => 'en', 'name' => 'Bow', 'slug' => 'bow', 'description' => 'Text']);
    }

    private function assertInShop(bool $expected): void
    {
        $count = $expected ? 1 : 0;
        $status = $expected ? 200 : 404;
        foreach (['sr' => 'masna', 'en' => 'bow'] as $locale => $slug) {
            $headers = ['Locale' => $locale];
            // A route keeps its controller between the requests of one test, and with it the language.
            collect(app('router')->getRoutes()->getRoutes())->each->flushController();
            $this->getJson('/api/products', $headers)->assertOk()->assertJsonCount($count);
            $this->getJson('/api/products/find-by-slug/'.$slug, $headers)->assertStatus($status);
            $this->getJson('/api/products/get-by-category-slug/trake', $headers)->assertOk()->assertJsonCount($count);
            $this->getJson('/api/products-and-categories', $headers)->assertOk()->assertJsonCount($count + 1); // And the category
        }
    }

    public function test_a_deleted_product_leaves_the_shop_and_comes_back_unchanged(): void
    {
        $this->assertInShop(true);
        $updatedAt = $this->product->fresh()->updated_at;
        $this->travel(1)->days();

        $this->delete('/admin/products/'.$this->product->id)->assertRedirect('/admin/products')->assertSessionHas('message', 'Product MAŠNA deleted!');
        $this->assertSoftDeleted($this->product);
        $this->assertInShop(false);
        $this->getJson('/admin/products/all')->assertJsonCount(0, 'json');
        $this->get('/admin/products/'.$this->product->id)->assertNotFound();
        $this->get('/admin/deleted-products')->assertInertia(fn (Assert $page) => $page->component('Admin/Products/DeletedProducts')
            ->has('products', 1)->where('products.0.name', 'Mašna')->where('products.0.product_image.path', '/storage/product/a.jpg'));

        $this->patch('/admin/products/'.$this->product->id.'/restore')->assertRedirect('/admin/deleted-products')->assertSessionHas('message', 'Product MAŠNA restored!');
        $this->assertNotSoftDeleted($this->product);
        $this->assertInShop(true);
        $this->assertSame(1, $this->product->product_images()->count());
        $this->assertEquals($updatedAt, $this->product->fresh()->updated_at); // The shop shows the last changed products first
        $this->get('/admin/deleted-products')->assertInertia(fn (Assert $page) => $page->has('products', 0));
    }

    public function test_old_orders_keep_a_deleted_product_and_their_emails_still_work(): void
    {
        $order = Order::create(['user_id' => User::factory()->create()->id, 'order_date' => now(), 'order_status_id' => Order::PENDING, 'price' => 1700, 'shipping_price' => 550]);
        $order->order_lines()->create(['product_id' => $this->product->id, 'quantity' => 1, 'price' => 1700]);
        $this->delete('/admin/products/'.$this->product->id);

        $this->get('/admin/orders/'.$order->id)->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('order.order_lines.0.product.name', 'Mašna'));
        $this->getJson('/admin/orders/all')->assertJsonPath("json.orders.{$order->id}.order_lines.0.product.name", 'Mašna');
        $this->patch('/admin/orders/'.$order->id.'/tracking-number', ['tracking_number' => 'PE123456789RS'])->assertSessionHasNoErrors();
        Mail::assertSent(OrderShipped::class, function (OrderShipped $mail) {
            $mail->assertSeeInHtml('Mašna');

            return true;
        });
    }

    public function test_a_deleted_product_cannot_be_ordered(): void
    {
        $this->product->delete();
        $this->postJson('/api/orders/create', ['email_address' => 'kupac@example.invalid', 'first_name' => 'Ana', 'last_name' => 'Anić',
            'delivery_method' => 'pickup', 'country_name' => 'Serbia', 'country_code' => '381', 'phone_number' => '601234567', 'price' => 1700,
            'order_lines' => [['product_id' => $this->product->id, 'quantity' => 1, 'price' => 1700, 'modifier_ids' => []]]])
            ->assertUnprocessable()->assertJsonValidationErrors('order_lines.0.product_id');

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_the_image_and_the_name_of_a_deleted_product_are_kept_for_it(): void
    {
        $this->product->delete();
        $this->delete('/admin/product/images/'.$this->product->product_image_id.'/delete')->assertSessionHasErrors('image');
        $this->assertDatabaseCount('product_images', 1);
        $this->post('/admin/products/create', ['name' => 'Mašna', 'description' => 'Opis', 'price' => 1, 'product_image_id' => $this->product->product_image_id])
            ->assertSessionHasErrors(['name' => 'A product with this name already exists, maybe among the deleted products.']);
    }

    public function test_only_an_admin_can_delete_and_restore(): void
    {
        $this->actingAs(User::factory()->create());
        $this->delete('/admin/products/'.$this->product->id)->assertRedirect('/login');
        $this->assertNotSoftDeleted($this->product);
        $this->product->delete();
        $this->patch('/admin/products/'.$this->product->id.'/restore')->assertRedirect('/login');
        $this->get('/admin/deleted-products')->assertRedirect('/login');
        $this->assertSoftDeleted($this->product);
    }

    public function test_a_product_that_is_not_deleted_cannot_be_restored(): void
    {
        $this->patch('/admin/products/'.$this->product->id.'/restore')->assertNotFound();
        $this->delete('/admin/products/999')->assertNotFound();
    }
}
