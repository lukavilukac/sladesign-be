<?php

namespace App\Http\Controllers\Api\Services\Product;

use App\Models\Category\Category;
use App\Models\Product\Product;
use Illuminate\Support\Collection;

interface IApiProductServiceInterface
{
    /** The last changed products first, or in the order of the trending products that the admin has set. */
    public function getProducts(int|null $limit, bool $trending = false): Collection;

    public function findBySlug(string $slug): Product;

    public function getProductsByCategory(Category $category): Collection;
}
