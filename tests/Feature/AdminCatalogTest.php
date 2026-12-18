<?php

namespace Tests\Feature;

use App\Models\Category\Category;
use App\Models\Image\CategoryImage\CategoryImage;
use App\Models\Image\ProductImage\ProductImage;
use App\Models\Modifier\Modifier;
use App\Models\ModifierGroup\ModifierGroup;
use App\Models\Product\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminCatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->admin()->create());
    }

    public function test_category_can_be_created_edited_and_translated(): void
    {
        $image = CategoryImage::create(['path' => '/storage/category/a.jpg']);
        $this->post('/admin/categories/create', ['name' => 'Šnale', 'description' => 'Opis', 'category_image_id' => $image->id])
            ->assertSessionHasNoErrors()->assertRedirect('/admin/categories');
        $category = Category::sole();
        $this->assertSame('snale', $category->slug);

        $this->put("/admin/categories/{$category->id}/update", ['name' => 'Trake', 'slug' => 'trake', 'description' => 'Novo',
            'en_name' => 'Ribbons', 'en_slug' => 'ribbons', 'en_description' => 'New', 'category_image_id' => $image->id])
            ->assertSessionHasNoErrors()->assertRedirect('/admin/categories');
        $this->get("/admin/categories/{$category->id}")->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Categories/CategoryUpdate')
            ->where('category.name', 'Trake')->where('category.en_name', 'Ribbons')->where('category.en_slug', 'ribbons'));
        $this->getJson('/admin/categories/all')->assertJsonPath('json.0.category_image.id', $image->id);
    }

    public function test_modifier_group_and_modifier_can_be_created_edited_and_translated(): void
    {
        $this->post('/admin/modifier-groups/create', ['name' => 'Boja', 'required' => true, 'is_multi' => false])
            ->assertSessionHasNoErrors()->assertRedirect('/admin/modifier-groups');
        $group = ModifierGroup::sole();
        $this->put("/admin/modifier-groups/{$group->id}/update", ['name' => 'Nijansa', 'en_name' => 'Shade'])
            ->assertSessionHasNoErrors()->assertRedirect('/admin/modifier-groups');
        $this->get("/admin/modifier-groups/{$group->id}")->assertInertia(fn (Assert $page) => $page
            ->where('modifierGroup.name', 'Nijansa')->where('modifierGroup.en_name', 'Shade'));

        $this->post('/admin/modifiers/create', ['value' => 'Crvena', 'description' => 'Opis', 'modifier_group_id' => $group->id])
            ->assertSessionHasNoErrors()->assertRedirect('/admin/modifiers');
        $modifier = Modifier::sole();
        $this->assertEquals(0, $modifier->price);
        $this->put("/admin/modifiers/{$modifier->id}/update", ['value' => 'Plava', 'description' => 'Opis', 'price' => 12.5,
            'modifier_group_id' => $group->id, 'en_value' => 'Blue', 'en_description' => 'Text'])
            ->assertSessionHasNoErrors()->assertRedirect('/admin/modifiers');
        $this->assertEquals(12.5, $modifier->fresh()->price);
        $this->get("/admin/modifiers/{$modifier->id}")->assertInertia(fn (Assert $page) => $page
            ->where('modifier.value', 'Plava')->where('modifier.en_value', 'Blue')->where('modifier.en_description', 'Text'));
    }

    public function test_product_can_be_created_with_its_relations(): void
    {
        $image = ProductImage::create(['path' => '/storage/product/a.jpg']);
        $category = Category::create(['name' => 'Trake', 'slug' => 'trake', 'description' => 'Opis',
            'category_image_id' => CategoryImage::create(['path' => '/storage/category/a.jpg'])->id]);
        $group = ModifierGroup::create(['name' => 'Boja']);

        $this->post('/admin/products/create', ['name' => 'Masna', 'description' => 'Opis', 'price' => 99.5,
            'product_image_id' => $image->id, 'product_image_ids' => [$image->id],
            'category_ids' => [$category->id], 'modifier_group_ids' => [$group->id]])
            ->assertSessionHasNoErrors()->assertRedirect('/admin/products');

        $this->get('/admin/products/'.Product::sole()->id)->assertInertia(fn (Assert $page) => $page
            ->where('product.slug', 'masna')
            ->where('product.categories.0.id', $category->id)
            ->where('product.modifier_groups.0.id', $group->id)
            ->where('product.product_images.0.id', $image->id));
    }

    public static function invalidForms(): array
    {
        return [
            ['/admin/products/create', ['name', 'description', 'price', 'product_image_id']],
            ['/admin/categories/create', ['name', 'description', 'category_image_id']],
            ['/admin/modifiers/create', ['value', 'description', 'modifier_group_id']],
            ['/admin/modifier-groups/create', ['name', 'required', 'is_multi']],
        ];
    }

    #[DataProvider('invalidForms')]
    public function test_empty_forms_are_rejected(string $url, array $errors): void
    {
        $this->post($url, [])->assertSessionHasErrors($errors);
    }

    public function test_product_image_can_be_deleted_with_its_files(): void
    {
        Storage::fake('public');
        $this->post('/admin/product/images/upload', ['image' => UploadedFile::fake()->image('a.png', 200, 200), 'alt' => 'A'])
            ->assertRedirect('/admin/product/images');

        $this->delete('/admin/product/images/'.ProductImage::sole()->id.'/delete')->assertRedirect('/admin/product/images');

        $this->assertDatabaseCount('product_images', 0);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_deleting_a_category_image_keeps_the_product_image_with_the_same_id(): void
    {
        Storage::fake('public');
        $product = ProductImage::create(['path' => '/a.jpg', 'title' => 'a.jpg']);
        $category = CategoryImage::create(['path' => '/b.jpg', 'title' => 'b.jpg']);
        $this->assertSame($product->id, $category->id);

        $this->delete("/admin/category/images/{$category->id}/delete")->assertRedirect('/admin/category/images');

        $this->assertDatabaseCount('category_images', 0);
        $this->assertDatabaseCount('product_images', 1);
    }

    public function test_a_main_image_in_use_is_not_deleted(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('product/a.jpg', 'image');
        Storage::disk('public')->put('category/a.jpg', 'image');
        $productImage = ProductImage::create(['path' => '/a.jpg', 'title' => 'a.jpg']);
        $categoryImage = CategoryImage::create(['path' => '/a.jpg', 'title' => 'a.jpg']);
        Product::create(['name' => 'A', 'slug' => 'a', 'description' => 'A', 'price' => 1, 'product_image_id' => $productImage->id]);
        Category::create(['name' => 'A', 'slug' => 'a', 'description' => 'A', 'category_image_id' => $categoryImage->id]);

        foreach (['product', 'category'] as $entity) {
            $this->delete("/admin/$entity/images/1/delete")->assertRedirect("/admin/$entity/images")->assertSessionHasErrors('image');
            $this->assertDatabaseCount($entity.'_images', 1);
            Storage::disk('public')->assertExists($entity.'/a.jpg');
        }
    }

    public function test_only_images_can_be_uploaded(): void
    {
        Storage::fake('public');
        foreach ([[], ['image' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')],
            ['image' => UploadedFile::fake()->createWithContent('a.png', 'not an image')]] as $data) {
            $this->post('/admin/product/images/upload', $data)->assertSessionHasErrors('image');
        }
        $this->assertDatabaseCount('product_images', 0);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_unknown_records_return_not_found(): void
    {
        foreach (['products/999', 'categories/999', 'modifiers/999', 'modifier-groups/999', 'orders/999', 'unknown/images'] as $path) {
            $this->get('/admin/'.$path)->assertNotFound();
        }
        $this->delete('/admin/product/images/999/delete')->assertNotFound();
    }

    public function test_every_admin_route_requires_an_admin(): void
    {
        $routes = collect(app('router')->getRoutes())->filter(fn ($route) => str_starts_with((string) $route->getName(), 'admin.'));
        $this->assertGreaterThan(30, $routes->count());
        foreach ($routes as $route) {
            $this->assertContains('auth', $route->gatherMiddleware(), $route->uri());
            $this->assertContains('admin', $route->gatherMiddleware(), $route->uri());
        }
    }
}
