<?php

namespace App\Http\Controllers\Admin;

use App\Models\Category\Category;
use App\Models\Image\CategoryImage\CategoryImage;
use App\Models\Image\CategoryImage\ImageCategoryUploadService;
use App\Models\Image\ProductImage\ImageProductUploadService;
use App\Models\Image\ProductImage\ProductImage;
use App\Models\Product\Product;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class ImageController
{

    private array $conf = [
        'product' => [
            'class' => ProductImage::class,
            'owner' => Product::class,
            'service' => ImageProductUploadService::class,
            'ratioWidth' => 4,
            'ratioHeight' => 5
        ],
        'category' => [
            'class' => CategoryImage::class,
            'owner' => Category::class,
            'service' => ImageCategoryUploadService::class,
            'ratioWidth' => 4,
            'ratioHeight' => 5
        ]
    ];

    public function index($entity)
    {
        $images = $this->conf[$entity]['class']::orderBy('id', 'desc')->get();

        return Inertia::render('Admin/Images/Images', ['images' => $images, 'ratioWidth' => $this->conf[$entity]['ratioWidth'], 'ratioHeight' => $this->conf[$entity]['ratioHeight'], 'entity' => $entity]);
    }

    public function all($entity)
    {
        $images = $this->conf[$entity]['class']::orderBy('id', 'desc')->get();

        return response()->json(['json' => $images]);
    }

    public function upload($entity, Request $request)
    {
        $data = $request->validate([
            'image' => 'required|image|mimes:jpg,jpeg,png,gif,bmp,webp|dimensions:min_width=1,min_height=1',
            'alt' => 'nullable|string|max:255',
        ]);

        $uploadService = new $this->conf[$entity]['service'];
        $uploadService->upload($data['image'], $data['alt'] ?? null, true);

        session()->flash('message', ucfirst($entity) . ' Image successfully Uploaded!');

        return to_route('admin.images.index', $entity);
    }

    public function delete($entity, $id)
    {
        // Product and category images have separate tables with overlapping ids.
        $image = $this->conf[$entity]['class']::findOrFail($id);

        // A deleted product needs its image too, because it can be restored.
        if ($this->conf[$entity]['owner']::withoutGlobalScope(SoftDeletingScope::class)->where($entity . '_image_id', $image->id)->exists()) {
            return to_route('admin.images.index', $entity)
                ->withErrors(['image' => "This image is the main image of a $entity, maybe a deleted one. Choose another main image first."]);
        }

        $image->delete();
        Storage::disk('public')->delete($entity . '/' . $image->title);
        if (!empty($image->thumbnail_path)) {
            Storage::disk('public')->delete($entity . '/thumbnails/' . $image->title);
        }

        session()->flash('message', 'Image is deleted successfully!');

        return to_route('admin.images.index', $entity);
    }
}
