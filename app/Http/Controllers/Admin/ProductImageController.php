<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\ProductImageRequest;
use App\Models\Product;
use App\Models\ProductImage;
use App\Services\ProductImageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ProductImageController extends Controller
{
    public function __construct(private ProductImageService $images) {}

    public function store(ProductImageRequest $request, Product $product)
    {
        $files = $request->file('images') ?? ($request->file('image') ? [$request->file('image')] : []);
        $created = $this->images->attachImages(
            $product,
            $files,
            $request->input('variant_id') ? (int) $request->input('variant_id') : null,
            $request->only(['alt_ar', 'alt_en', 'alt_he']),
            $request->user(),
            $request->input('upload_command')
        );

        return $request->expectsJson()
            ? response()->json(['images' => $created], 201)
            : redirect()->route('admin.products.show', $product)->with('notice', __('media.uploaded'));
    }

    public function setPrimary(Request $request, Product $product, ProductImage $image)
    {
        Gate::authorize('catalog.manage_media');
        abort_unless($image->product_id === $product->id, 404);

        $this->images->setPrimary($product, $image);

        return $request->expectsJson()
            ? response()->noContent()
            : redirect()->route('admin.products.show', $product)->with('notice', __('media.updated'));
    }

    public function reorder(Request $request, Product $product)
    {
        Gate::authorize('catalog.manage_media');
        $data = $request->validate([
            'order' => ['required', 'array', 'min:1'],
            'order.*' => ['integer'],
        ]);

        $this->images->reorder($product, $data['order']);

        return $request->expectsJson()
            ? response()->noContent()
            : redirect()->route('admin.products.show', $product)->with('notice', __('media.updated'));
    }

    public function replace(ProductImageRequest $request, ProductImage $image)
    {
        $file = $request->file('image') ?? ($request->file('images')[0] ?? null);
        abort_unless($file !== null, 422);

        $updated = $this->images->replaceImage(
            $image,
            $file,
            $request->only(['alt_ar', 'alt_en', 'alt_he']),
            $request->user()
        );

        return $request->expectsJson()
            ? response()->json(['image' => $updated])
            : redirect()->route('admin.products.show', $image->product_id)->with('notice', __('media.updated'));
    }

    public function destroy(Request $request, ProductImage $image)
    {
        Gate::authorize('catalog.manage_media');
        $productId = $image->product_id;
        $this->images->removeImage($image);

        return $request->expectsJson()
            ? response()->noContent()
            : redirect()->route('admin.products.show', $productId)->with('notice', __('media.deleted'));
    }
}
