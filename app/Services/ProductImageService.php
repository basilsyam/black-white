<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductImage;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class ProductImageService
{
    public function __construct(private MediaService $media) {}

    /**
     * @param  array<int, UploadedFile>  $files
     * @return array<int, ProductImage>
     */
    public function attachImages(
        Product $product,
        array $files,
        ?int $variantId = null,
        array $alts = [],
        ?User $actor = null
    ): array {
        $sizes = config('media.product_sizes', ['card' => 400, 'detail' => 800, 'gallery' => 1400]);
        $hasPrimary = $product->images()->where('is_primary', true)->exists();
        $nextOrder = (int) ($product->images()->max('sort_order') ?? -1) + 1;
        $created = [];

        foreach ($files as $index => $file) {
            $asset = $this->media->storeImage($file, "products/{$product->id}", $sizes, $actor);

            try {
                $detailVariant = $asset->variants['detail'] ?? reset($asset->variants);
                $image = DB::transaction(function () use ($product, $variantId, $asset, $detailVariant, $alts, &$hasPrimary, &$nextOrder, $index) {
                    $isPrimary = ! $hasPrimary && $index === 0;
                    if ($isPrimary) {
                        $hasPrimary = true;
                    }

                    return $product->images()->create([
                        'variant_id' => $variantId,
                        'media_asset_id' => $asset->id,
                        'path' => $detailVariant['path'] ?? '',
                        'width' => $detailVariant['width'] ?? $asset->width,
                        'height' => $detailVariant['height'] ?? $asset->height,
                        'alt_ar' => $alts['alt_ar'] ?? null,
                        'alt_en' => $alts['alt_en'] ?? null,
                        'alt_he' => $alts['alt_he'] ?? null,
                        'is_primary' => $isPrimary,
                        'sort_order' => $nextOrder++,
                    ]);
                });

                $created[] = $image;
            } catch (\Throwable $e) {
                $this->media->deleteAssetIfUnreferenced($asset);

                throw $e;
            }
        }

        return $created;
    }

    public function setPrimary(Product $product, ProductImage $image): void
    {
        DB::transaction(function () use ($product, $image) {
            $product->images()->update(['is_primary' => false]);
            $image->update(['is_primary' => true]);
        });
    }

    /**
     * @param  array<int, int|string>  $orderedIds
     */
    public function reorder(Product $product, array $orderedIds): void
    {
        DB::transaction(function () use ($product, $orderedIds) {
            foreach (array_values($orderedIds) as $index => $id) {
                $product->images()->whereKey((int) $id)->update(['sort_order' => $index]);
            }
        });
    }

    public function replaceImage(ProductImage $image, UploadedFile $file, array $alts = [], ?User $actor = null): ProductImage
    {
        $sizes = config('media.product_sizes', ['card' => 400, 'detail' => 800, 'gallery' => 1400]);
        $newAsset = $this->media->storeImage($file, "products/{$image->product_id}", $sizes, $actor);
        $oldAsset = $image->mediaAsset;

        try {
            $detailVariant = $newAsset->variants['detail'] ?? reset($newAsset->variants);
            DB::transaction(function () use ($image, $newAsset, $detailVariant, $alts) {
                $image->update([
                    'media_asset_id' => $newAsset->id,
                    'path' => $detailVariant['path'] ?? '',
                    'width' => $detailVariant['width'] ?? $newAsset->width,
                    'height' => $detailVariant['height'] ?? $newAsset->height,
                    'alt_ar' => $alts['alt_ar'] ?? $image->alt_ar,
                    'alt_en' => $alts['alt_en'] ?? $image->alt_en,
                    'alt_he' => $alts['alt_he'] ?? $image->alt_he,
                ]);
            });
        } catch (\Throwable $e) {
            $this->media->deleteAssetIfUnreferenced($newAsset);

            throw $e;
        }

        $this->media->deleteAssetIfUnreferenced($oldAsset);

        return $image->refresh();
    }

    public function removeImage(ProductImage $image): void
    {
        $asset = $image->mediaAsset;
        $product = $image->product;
        $wasPrimary = $image->is_primary;

        DB::transaction(function () use ($image, $product, $wasPrimary) {
            $image->forceDelete();

            if ($wasPrimary && $product !== null) {
                $next = $product->images()->orderBy('sort_order')->first();
                $next?->update(['is_primary' => true]);
            }
        });

        $this->media->deleteAssetIfUnreferenced($asset);
    }
}
