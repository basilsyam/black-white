<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductImage;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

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
        ?User $actor = null,
        ?string $uploadCommand = null
    ): array {
        $commandKey = null;
        $payloadHash = null;
        $useIdempotency = $uploadCommand !== null
            && $uploadCommand !== ''
            && Schema::hasTable('product_image_upload_commands');

        if ($useIdempotency) {
            $fileHashes = array_map(
                fn (UploadedFile $file) => hash_file('sha256', (string) $file->getRealPath()) ?: '',
                $files
            );
            $commandKey = hash('sha256', ($actor?->id ?? 0).'|'.$product->id.'|'.$uploadCommand);
            $payloadHash = hash('sha256', json_encode([
                'variant_id' => $variantId,
                'alt_ar' => $alts['alt_ar'] ?? null,
                'alt_en' => $alts['alt_en'] ?? null,
                'alt_he' => $alts['alt_he'] ?? null,
                'files' => $fileHashes,
            ], JSON_THROW_ON_ERROR));

            $existing = DB::table('product_image_upload_commands')->where('command_key', $commandKey)->first();
            if ($existing !== null) {
                if (! hash_equals((string) $existing->payload_hash, $payloadHash)) {
                    throw new ConflictHttpException(__('catalog.stale_update'));
                }

                $ids = json_decode((string) $existing->image_ids, true) ?: [];

                return $product->images()->whereIn('id', $ids)->orderBy('sort_order')->get()->all();
            }
        }

        $sizes = config('media.product_sizes', ['card' => 400, 'detail' => 800, 'gallery' => 1400]);
        $assets = [];
        try {
            foreach ($files as $file) {
                $assets[] = $this->media->storeImage($file, "products/{$product->id}", $sizes, $actor);
            }

            $created = DB::transaction(function () use ($product, $variantId, $assets, $alts, $useIdempotency, $commandKey, $payloadHash, $actor) {
                Product::whereKey($product->id)->lockForUpdate()->firstOrFail(['id']);

                if ($useIdempotency && $commandKey !== null && $payloadHash !== null) {
                    $existing = DB::table('product_image_upload_commands')->where('command_key', $commandKey)->lockForUpdate()->first();
                    if ($existing !== null) {
                        if (! hash_equals((string) $existing->payload_hash, $payloadHash)) {
                            throw new ConflictHttpException(__('catalog.stale_update'));
                        }

                        return null;
                    }
                }

                $state = $product->images()->reorder()
                    ->selectRaw('MAX(sort_order) as last_order, MAX(CASE WHEN is_primary THEN 1 ELSE 0 END) as has_primary')
                    ->first();
                $nextOrder = (int) ($state->last_order ?? -1) + 1;
                $created = [];
                foreach ($assets as $index => $asset) {
                    $variants = $asset->variants;
                    $detailVariant = $variants['detail'] ?? reset($variants);

                    $created[] = $product->images()->create([
                        'variant_id' => $variantId,
                        'media_asset_id' => $asset->id,
                        'path' => $detailVariant['path'] ?? '',
                        'width' => $detailVariant['width'] ?? $asset->width,
                        'height' => $detailVariant['height'] ?? $asset->height,
                        'alt_ar' => $alts['alt_ar'] ?? null,
                        'alt_en' => $alts['alt_en'] ?? null,
                        'alt_he' => $alts['alt_he'] ?? null,
                        'is_primary' => ! $state->has_primary && $index === 0,
                        'sort_order' => $nextOrder++,
                    ]);
                }

                if ($useIdempotency && $commandKey !== null && $payloadHash !== null) {
                    DB::table('product_image_upload_commands')->insert([
                        'command_key' => $commandKey,
                        'payload_hash' => $payloadHash,
                        'product_id' => $product->id,
                        'actor_id' => $actor?->id,
                        'image_ids' => json_encode(array_map(fn (ProductImage $img) => $img->id, $created), JSON_THROW_ON_ERROR),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                return $created;
            });

            if ($created === null && $commandKey !== null) {
                foreach ($assets as $asset) {
                    $this->media->deleteAssetIfUnreferenced($asset);
                }
                $existing = DB::table('product_image_upload_commands')->where('command_key', $commandKey)->first();
                $ids = json_decode((string) ($existing->image_ids ?? '[]'), true) ?: [];

                return $product->images()->whereIn('id', $ids)->orderBy('sort_order')->get()->all();
            }

            return $created ?? [];
        } catch (\Throwable $e) {
            foreach ($assets as $asset) {
                $this->media->deleteAssetIfUnreferenced($asset);
            }
            throw $e;
        }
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
