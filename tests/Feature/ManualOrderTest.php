<?php

namespace Tests\Feature;

use App\Models\Category\Category;
use App\Models\Image\CategoryImage\CategoryImage;
use App\Models\Image\ProductImage\ProductImage;
use App\Models\Product\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ManualOrderTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, int> */
    private array $ids;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->admin()->create());
        $productImage = ProductImage::create(['path' => '/a.jpg', 'thumbnail_path' => '/a.jpg'])->id;
        $categoryImage = CategoryImage::create(['path' => '/a.jpg', 'thumbnail_path' => '/a.jpg'])->id;
        // E is the last updated one
        foreach (['A', 'B', 'C', 'D', 'E'] as $name) {
            $this->travel(1)->hours();
            $data = ['name' => $name, 'slug' => strtolower($name), 'description' => 'Opis'];
            $product = Product::create($data + ['price' => 100, 'product_image_id' => $productImage]);
            $category = Category::create($data + ['category_image_id' => $categoryImage]);
            $this->assertSame($product->id, $category->id);
            $this->ids[$name] = $product->id;
        }
        $this->travel(1)->hours();
    }

    private function names(string $url, string $locale = 'sr', ?string $key = null): string
    {
        // A route keeps its controller between the requests of one test, and with it the language.
        collect(app('router')->getRoutes()->getRoutes())->each->flushController();

        return collect($this->getJson($url, ['Locale' => $locale])->assertOk()->json($key))->pluck('name')->implode('');
    }

    #[TestWith(['products'])]
    #[TestWith(['categories'])]
    public function test_numbers_go_first_and_the_rest_by_the_last_update(string $entity): void
    {
        $this->assertSame('EDCBA', $this->names("/api/$entity"));

        $this->patch("/admin/$entity/order", ['orders' => [$this->ids['B'] => 10, $this->ids['D'] => 2, $this->ids['A'] => '']])
            ->assertRedirect("/admin/$entity")->assertSessionHas('message', "Order of $entity saved!");
        foreach (['sr', 'en'] as $locale) {
            $this->assertSame('DBECA', $this->names("/api/$entity", $locale));
            $this->assertSame('DBEC', $this->names("/api/$entity?limit=4", $locale));
        }
        $this->assertSame('DBECA', $this->names("/admin/$entity/all", key: 'json'));

        // Equal numbers: the last updated first. An empty one goes back among the rest.
        $this->patch("/admin/$entity/order", ['orders' => [$this->ids['A'] => 10, $this->ids['D'] => null]]);
        $this->assertSame('BAEDC', $this->names("/api/$entity"));
    }

    public function test_saving_the_order_is_not_an_update(): void
    {
        $dates = fn () => [Product::pluck('updated_at', 'id')->toArray(), Category::pluck('updated_at', 'id')->toArray()];
        $before = $dates();

        $this->patch('/admin/products/order', ['orders' => [$this->ids['A'] => 1]]);
        $this->patch('/admin/categories/order', ['orders' => [$this->ids['A'] => 1]]);

        $this->assertEquals($before, $dates());
        $this->assertSame(1, Product::find($this->ids['A'])->order_trending);
    }

    public function test_the_trending_order_does_not_change_the_search(): void
    {
        $this->patch('/admin/products/order', ['orders' => [$this->ids['A'] => 1]]);

        $this->assertSame('EDCBA', substr($this->names('/api/products-and-categories'), 0, 5));
        $this->assertArrayNotHasKey('order_trending', $this->getJson('/api/products-and-categories')->json(0));
    }

    public function test_editing_a_product_or_a_category_keeps_its_number(): void
    {
        Product::saveManualOrder([$this->ids['A'] => 3]);
        Category::saveManualOrder([$this->ids['A'] => 3]);
        $data = ['name' => 'A', 'en_name' => 'A', 'slug' => 'a', 'en_slug' => 'a', 'description' => 'Novo', 'en_description' => 'New'];

        $this->put('/admin/products/'.$this->ids['A'].'/update', $data + ['price' => 100, 'product_image_id' => 1])->assertSessionHasNoErrors();
        $this->put('/admin/categories/'.$this->ids['A'].'/update', $data + ['category_image_id' => 1])->assertSessionHasNoErrors();

        $this->assertSame(3, Product::find($this->ids['A'])->order_trending);
        $this->assertSame(3, Category::find($this->ids['A'])->order);
    }

    #[TestWith([0])]
    #[TestWith([-1])]
    #[TestWith([1.5])]
    #[TestWith([10000])]
    #[TestWith(['abc'])]
    public function test_a_wrong_number_saves_nothing(mixed $number): void
    {
        foreach (['products', 'categories'] as $entity) {
            $this->patch("/admin/$entity/order", ['orders' => [$this->ids['A'] => 1, $this->ids['B'] => $number]])
                ->assertSessionHasErrors('orders.'.$this->ids['B']);
        }
        $this->assertSame(0, Product::whereNotNull('order_trending')->count());
        $this->assertSame(0, Category::whereNotNull('order')->count());
    }

    public function test_only_an_admin_can_save_the_order(): void
    {
        $this->actingAs(User::factory()->create());
        foreach (['products', 'categories'] as $entity) {
            $this->patch("/admin/$entity/order", ['orders' => [$this->ids['A'] => 1]])->assertRedirect('/login');
        }
        $this->assertSame(0, Product::whereNotNull('order_trending')->count());
    }

    public function test_the_migration_numbers_the_existing_categories_in_their_old_order(): void
    {
        $migration = require database_path('migrations/2026_12_24_120000_add_order_to_products_and_categories_tables.php');
        $migration->down();
        DB::table('categories')->where('id', $this->ids['B'])->delete();
        $updated = Category::pluck('updated_at', 'name');
        $migration->up();

        $this->assertSame(['A' => 1, 'C' => 2, 'D' => 3, 'E' => 4], Category::orderBy('id')->pluck('order', 'name')->all());
        $this->assertEquals($updated, Category::pluck('updated_at', 'name'));
        $this->assertSame('ACDE', $this->names('/api/categories'));
        $this->assertSame('EDCBA', $this->names('/api/products'));
    }
}
