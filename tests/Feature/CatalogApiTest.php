<?php

namespace Tests\Feature;

use App\Models\Category\Category;
use App\Models\Category\CategoryTranslation;
use App\Models\Image\CategoryImage\CategoryImage;
use App\Models\Image\ProductImage\ProductImage;
use App\Models\Modifier\Modifier;
use App\Models\Modifier\ModifierTranslation;
use App\Models\ModifierGroup\ModifierGroup;
use App\Models\ModifierGroup\ModifierGroupTranslation;
use App\Models\Product\Product;
use App\Models\Product\ProductTranslation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class CatalogApiTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $image = ProductImage::create(['path' => '/storage/product/a.jpg', 'thumbnail_path' => '/storage/product/thumbnails/a.jpg']);
        $categoryImage = CategoryImage::create(['path' => '/storage/category/a.jpg', 'thumbnail_path' => '/storage/category/thumbnails/a.jpg']);
        $this->product = Product::create(['name' => 'Masna', 'slug' => 'masna', 'description' => 'Opis',
            'price' => 100, 'product_image_id' => $image->id]);
        $this->product->product_images()->attach($image->id);
        ProductTranslation::create(['product_id' => $this->product->id, 'locale' => 'en',
            'name' => 'Bow', 'slug' => 'bow', 'description' => 'Description']);
        $this->category = Category::create(['name' => 'Ukrasi', 'slug' => 'ukrasi', 'description' => 'Opis',
            'category_image_id' => $categoryImage->id]);
        CategoryTranslation::create(['category_id' => $this->category->id, 'locale' => 'en',
            'name' => 'Accessories', 'slug' => 'accessories', 'description' => 'Description']);
        $this->product->categories()->attach($this->category->id);

        $group = ModifierGroup::create(['name' => 'Velicina']);
        ModifierGroupTranslation::create(['modifier_group_id' => $group->id, 'locale' => 'en', 'name' => 'Size']);
        $modifier = Modifier::create(['modifier_group_id' => $group->id, 'value' => 'Velika', 'description' => 'Opis', 'price' => 10]);
        ModifierTranslation::create(['modifier_id' => $modifier->id, 'locale' => 'en', 'name' => 'Large', 'description' => 'Wide']);
        $this->product->modifier_groups()->attach($group->id);
    }

    public function test_reading_the_catalog_does_not_use_up_the_limit_for_orders(): void
    {
        foreach (range(1, 61) as $visit) {
            $this->getJson('/api/categories')->assertOk()->assertHeader('X-RateLimit-Limit', 600);
        }

        $this->postJson('/api/orders/create')->assertUnprocessable()
            ->assertHeader('X-RateLimit-Limit', 60)->assertHeader('X-RateLimit-Remaining', 59);
    }

    // Laravel keeps the controller (and its locale-specific service) for the whole test, so each test uses one locale.
    public static function locales(): array
    {
        return [
            'sr' => ['sr', ['product' => 'Masna', 'slug' => 'masna', 'category' => 'Ukrasi', 'category_slug' => 'ukrasi',
                'group' => 'Velicina', 'modifier' => 'Velika', 'product_type' => 'proizvod', 'category_type' => 'kategorija']],
            'en' => ['en', ['product' => 'Bow', 'slug' => 'bow', 'category' => 'Accessories', 'category_slug' => 'accessories',
                'group' => 'Size', 'modifier' => 'Large', 'product_type' => 'product', 'category_type' => 'category']],
        ];
    }

    #[DataProvider('locales')]
    public function test_catalog_is_localized(string $locale, array $expected): void
    {
        $other = Product::create(['name' => 'Druga', 'slug' => 'druga', 'description' => 'Opis', 'price' => 1,
            'product_image_id' => $this->product->product_image_id]);
        $other->forceFill(['updated_at' => now()->subDay()])->save();
        $headers = ['Locale' => $locale];

        $this->getJson('/api/products/find-by-slug/'.$expected['slug'], $headers)->assertOk()
            ->assertJsonPath('id', $this->product->id)
            ->assertJsonPath('name', $expected['product'])
            ->assertJsonPath('product_images.0.path', '/storage/product/a.jpg')
            ->assertJsonPath('modifier_groups.0.name', $expected['group'])
            ->assertJsonPath('modifier_groups.0.modifiers.0.value', $expected['modifier']);

        $this->getJson('/api/products/get-by-category-slug/'.$expected['category_slug'], $headers)->assertOk()
            ->assertJsonCount(1)->assertJsonPath('0.slug', $expected['slug']);

        $this->getJson('/api/products', $headers)->assertOk()->assertJsonCount(2);
        $this->getJson('/api/products?limit=1', $headers)->assertOk()->assertJsonCount(1)
            ->assertJsonPath('0.slug', $expected['slug']);

        $this->getJson('/api/categories', $headers)->assertOk()
            ->assertJsonPath('0.name', $expected['category'])
            ->assertJsonPath('0.category_image.path', '/storage/category/a.jpg');

        $this->getJson('/api/products-and-categories', $headers)->assertOk()->assertJsonCount(3)
            ->assertJsonPath('0.type', $expected['product_type'])
            ->assertJsonPath('0.slug', $expected['slug'])
            ->assertJsonPath('0.thumbnail_path', '/storage/product/thumbnails/a.jpg')
            ->assertJsonMissingPath('0.price')
            ->assertJsonPath('2.type', $expected['category_type'])
            ->assertJsonPath('2.slug', $expected['category_slug']);
    }

    public function test_untranslated_catalog_falls_back_to_the_default_language(): void
    {
        ProductTranslation::query()->delete();
        CategoryTranslation::query()->delete();
        ModifierGroupTranslation::query()->delete();
        ModifierTranslation::query()->delete();
        $headers = ['Locale' => 'en'];

        $this->getJson('/api/products/find-by-slug/masna', $headers)->assertOk()
            ->assertJsonPath('name', 'Masna')
            ->assertJsonPath('modifier_groups.0.name', 'Velicina')
            ->assertJsonPath('modifier_groups.0.modifiers.0.value', 'Velika')
            ->assertJsonPath('modifier_groups.0.modifiers.0.description', 'Opis');
        $this->getJson('/api/products/get-by-category-slug/ukrasi', $headers)->assertOk()
            ->assertJsonPath('0.slug', 'masna');
    }

    #[TestWith(['sr'])]
    #[TestWith(['en'])]
    public function test_unknown_slugs_return_not_found(string $locale): void
    {
        $this->getJson('/api/products/find-by-slug/missing', ['Locale' => $locale])->assertNotFound();
        $this->getJson('/api/products/get-by-category-slug/missing', ['Locale' => $locale])->assertNotFound();
    }
}
