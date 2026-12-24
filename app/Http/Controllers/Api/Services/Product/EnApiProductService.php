<?php

namespace App\Http\Controllers\Api\Services\Product;

use App\Models\Category\Category;
use App\Models\Product\Product;
use App\Models\Product\ProductTranslation;
use Illuminate\Support\Collection;

class EnApiProductService implements IApiProductServiceInterface
{
    public function getProducts(int|null $limit, bool $trending = false): Collection
    {
        return Product::query()
            ->when($trending, fn ($query) => $query->inManualOrder(), fn ($query) => $query->orderBy('updated_at', 'desc'))
            ->when($limit, function ($query) use ($limit) {
                $query->limit($limit);
            })
            ->with([
                'product_image',
                'product_translations' => function ($query) {
                    $query->where('locale', 'en');
                }
            ])
            ->get()
            ->map(function ($product) {
                $translation = $product->product_translations->first();
                if ($translation) {
                    $product->name = $translation->name;
                    $product->description = $translation->description;
                    $product->slug = $translation->slug;
                }

                return $product;
            });
    }

    public function findBySlug(string $slug): Product
    {
        $productTranslation = ProductTranslation::with('product.modifier_groups.modifiers')
            ->where('slug', $slug)
            ->where('locale', 'en')
            ->whereHas('product') // Not a deleted one
            ->first();

        if (! $productTranslation) {
            // Lists link untranslated products by their default slug.
            $product = Product::with('product_image', 'modifier_groups.modifiers', 'product_images')
                ->where('slug', $slug)
                ->firstOrFail();
            $this->translateModifiersAndModifierGroupsForProduct($product);

            return $product;
        }

        $product = $productTranslation->product->load(['product_image', 'product_images']);

        $product->name = $productTranslation->name ?: $product->name;
        $product->slug = $productTranslation->slug ?: $product->slug;
        $product->description = $productTranslation->description ?: $product->description;
        $this->translateModifiersAndModifierGroupsForProduct($product);

        return $product;
    }

    public function getProductsByCategory(Category $category): Collection
    {
        return $category->products()
            ->with([
                'product_image',
                'product_images',
                'product_translations' => function ($query) {
                    $query->where('locale', 'en');
                }
            ])
            ->get()->map(function ($product) {
                $translation = $product->product_translations->first();
                if ($translation) {
                    $product->name = $translation->name;
                    $product->description = $translation->description;
                    $product->slug = $translation->slug;
                }

                return $product;
            });
    }

    private function translateModifiersAndModifierGroupsForProduct(&$product)
    {
        foreach ($product->modifier_groups as $modifier_group) {
            $groupTranslation = $modifier_group->modifier_group_translations()->where('locale', 'en')->first();
            $modifier_group->name = $groupTranslation?->name ?: $modifier_group->name;
            foreach ($modifier_group->modifiers as $modifier) {
                $translation = $modifier->modifier_translations()->where('locale', 'en')->first();
                $modifier->value = $translation?->name ?: $modifier->value;
                $modifier->description = $translation?->description ?: $modifier->description;
            }
        }
    }

}
