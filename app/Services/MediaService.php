<?php

namespace App\Services;

use App\Models\Banner;
use App\Models\MediaAsset;
use App\Models\ProductImage;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class MediaService
{
    /**
     * Validate, optimize, and store an uploaded image across configured responsive sizes.
     *
     * @param  array<string, int>  $targetWidths
     */
    public function storeImage(UploadedFile $file, string $directory, array $targetWidths, ?User $actor = null): MediaAsset
    {
        $realPath = $file->getRealPath();
        if ($realPath === false || ! is_readable($realPath)) {
            throw ValidationException::withMessages(['image' => __('media.invalid_image')]);
        }

        $maxBytes = (int) config('media.max_file_size_kb', 5120) * 1024;
        $bytes = @file_get_contents($realPath, false, null, 0, $maxBytes + 1);
        if ($bytes === false || $bytes === '') {
            throw ValidationException::withMessages(['image' => __('media.invalid_image')]);
        }

        if (strlen($bytes) > $maxBytes) {
            throw ValidationException::withMessages(['image' => __('media.file_too_large')]);
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detectedMime = $finfo->buffer($bytes);
        $allowedMimes = config('media.allowed_mimes', ['image/jpeg', 'image/png', 'image/webp']);
        if (! is_string($detectedMime) || ! in_array($detectedMime, $allowedMimes, true)) {
            throw ValidationException::withMessages(['image' => __('media.unsupported_mime')]);
        }

        $info = @getimagesizefromstring($bytes);
        if ($info === false || empty($info[0]) || empty($info[1])) {
            throw ValidationException::withMessages(['image' => __('media.invalid_image')]);
        }

        [$origWidth, $origHeight] = [$info[0], $info[1]];
        if ($origWidth > (int) config('media.max_source_width', 5000) || $origHeight > (int) config('media.max_source_height', 5000)) {
            throw ValidationException::withMessages(['image' => __('media.dimensions_too_large')]);
        }

        // Allow for the decoded GD canvas, EXIF rotation or resampling, and encoding buffers.
        $limit = ini_parse_quantity((string) ini_get('memory_limit'));
        $workingBytes = $origWidth * $origHeight * 8 + 12 * 1024 * 1024;
        if ($limit > 0 && $workingBytes > $limit - memory_get_usage(true)) {
            throw ValidationException::withMessages(['image' => __('media.dimensions_too_large')]);
        }

        $source = @imagecreatefromstring($bytes);
        if ($source === false) {
            throw ValidationException::withMessages(['image' => __('media.invalid_image')]);
        }

        $checksum = hash('sha256', $bytes);
        $sizeBytes = strlen($bytes);
        unset($bytes, $finfo);
        $disk = (string) config('media.disk', 'public');
        $writtenPaths = [];

        try {
            if ($detectedMime === 'image/jpeg') {
                $source = $this->applyExifOrientation($source, $realPath);
                $origWidth = imagesx($source);
                $origHeight = imagesy($source);
            }

            $baseName = Str::uuid()->toString();
            $safeDir = trim(str_replace(['..', '\\'], ['', '/'], $directory), '/');
            $useWebp = function_exists('imagewebp');
            $variants = [];
            $previousWidth = null;
            if ($detectedMime === 'image/png') {
                imagesavealpha($source, true);
            }

            $lastSize = array_key_last($targetWidths);
            foreach ($targetWidths as $sizeKey => $maxWidth) {
                $targetW = min($maxWidth, $origWidth);
                $targetH = max(1, (int) round($origHeight * ($targetW / $origWidth)));

                // Small originals may already fit several output sizes. Keep distinct paths.
                if ($targetW !== $previousWidth) {
                    unset($encoded);
                    $resized = $targetW === $origWidth
                        ? $source
                        : $this->resizeGdImage($source, $origWidth, $origHeight, $targetW, $targetH);
                    if ($sizeKey === $lastSize) {
                        unset($source);
                    }
                    [$encoded, $ext, $outMime] = $this->encodeGdImage($resized, $detectedMime, $useWebp);
                    unset($resized);
                    $previousWidth = $targetW;
                }

                $path = "{$safeDir}/{$baseName}-{$sizeKey}.{$ext}";
                if (! Storage::disk($disk)->put($path, $encoded)) {
                    throw new \RuntimeException('Failed to store optimized image.');
                }

                $writtenPaths[] = $path;
                $variants[$sizeKey] = [
                    'path' => $path,
                    'width' => $targetW,
                    'height' => $targetH,
                    'mime_type' => $outMime,
                ];
            }

            return MediaAsset::create([
                'disk' => $disk,
                'original_filename' => basename($file->getClientOriginalName()),
                'mime_type' => $detectedMime,
                'size_bytes' => $sizeBytes,
                'width' => $origWidth,
                'height' => $origHeight,
                'variants' => $variants,
                'checksum' => $checksum,
                'uploaded_by' => $actor?->id,
            ]);
        } catch (Throwable $e) {
            foreach ($writtenPaths as $path) {
                Storage::disk($disk)->delete($path);
            }

            throw $e;
        } finally {
            unset($source);
        }
    }

    public function deleteAssetIfUnreferenced(?MediaAsset $asset): void
    {
        if ($asset === null) {
            return;
        }

        $usedInProducts = ProductImage::withTrashed()->where('media_asset_id', $asset->id)->exists();
        $usedInBanners = Banner::withTrashed()
            ->where(function ($q) use ($asset) {
                $q->where('desktop_media_id', $asset->id)
                    ->orWhere('mobile_media_id', $asset->id);
            })
            ->exists();

        $usedInSections = \App\Support\RequestSchema::hasTable('homepage_sections')
            && \App\Models\HomepageSection::query()->where(function ($q) use ($asset) {
                foreach (\App\Models\HomepageSection::DEVICES as $device) {
                    $q->orWhere("{$device}_media_id", $asset->id);
                }
            })->exists();

        if ($usedInProducts || $usedInBanners || $usedInSections) {
            return;
        }

        foreach ($asset->variants ?? [] as $variant) {
            if (! empty($variant['path'])) {
                Storage::disk($asset->disk)->delete($variant['path']);
            }
        }

        $asset->delete();
    }

    private function applyExifOrientation(\GdImage $image, string $path): \GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data($path);
        $orientation = (int) ($exif['Orientation'] ?? 1);

        $rotated = match ($orientation) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => null,
        };

        if ($rotated instanceof \GdImage) {
            imagedestroy($image);

            return $rotated;
        }

        return $image;
    }

    private function resizeGdImage(\GdImage $source, int $srcW, int $srcH, int $dstW, int $dstH): \GdImage
    {
        $canvas = imagecreatetruecolor($dstW, $dstH);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
        imagefilledrectangle($canvas, 0, 0, $dstW, $dstH, $transparent);
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $dstW, $dstH, $srcW, $srcH);

        return $canvas;
    }

    /**
     * @return array{string, string, string}
     */
    private function encodeGdImage(\GdImage $image, string $sourceMime, bool $useWebp): array
    {
        ob_start();
        if ($useWebp) {
            imagewebp($image, null, (int) config('media.quality.webp', 84));
            $data = (string) ob_get_clean();

            return [$data, 'webp', 'image/webp'];
        }

        if ($sourceMime === 'image/png') {
            imagepng($image, null, (int) config('media.quality.png', 6));
            $data = (string) ob_get_clean();

            return [$data, 'png', 'image/png'];
        }

        imagejpeg($image, null, (int) config('media.quality.jpeg', 86));
        $data = (string) ob_get_clean();

        return [$data, 'jpg', 'image/jpeg'];
    }
}
