<?php

namespace App\Services;

use App\Models\Banner;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class BannerService
{
    public function __construct(private MediaService $media) {}

    /**
     * @return Collection<int, Banner>
     */
    public function activeBanners(): Collection
    {
        return Banner::query()
            ->currentlyActive()
            ->with(['desktopMedia', 'mobileMedia'])
            ->orderBy('sort_order')
            ->latest('id')
            ->get();
    }

    public function create(
        array $data,
        UploadedFile $desktopImage,
        ?UploadedFile $mobileImage = null,
        ?User $actor = null
    ): Banner {
        $sizes = config('media.banner_sizes', ['desktop' => 1600, 'mobile' => 800]);
        $desktopAsset = $this->media->storeImage($desktopImage, 'banners/desktop', ['desktop' => $sizes['desktop']], $actor);
        $mobileAsset = $mobileImage
            ? $this->media->storeImage($mobileImage, 'banners/mobile', ['mobile' => $sizes['mobile']], $actor)
            : null;

        try {
            return DB::transaction(function () use ($data, $desktopAsset, $mobileAsset) {
                $data['desktop_media_id'] = $desktopAsset->id;
                $data['mobile_media_id'] = $mobileAsset?->id;

                return Banner::create($data)->load(['desktopMedia', 'mobileMedia']);
            });
        } catch (\Throwable $e) {
            $this->media->deleteAssetIfUnreferenced($desktopAsset);
            $this->media->deleteAssetIfUnreferenced($mobileAsset);

            throw $e;
        }
    }

    public function update(
        Banner $banner,
        array $data,
        ?UploadedFile $desktopImage = null,
        ?UploadedFile $mobileImage = null,
        ?User $actor = null
    ): Banner {
        $sizes = config('media.banner_sizes', ['desktop' => 1600, 'mobile' => 800]);
        $oldDesktop = $banner->desktopMedia;
        $oldMobile = $banner->mobileMedia;

        $newDesktop = $desktopImage
            ? $this->media->storeImage($desktopImage, 'banners/desktop', ['desktop' => $sizes['desktop']], $actor)
            : null;
        $newMobile = $mobileImage
            ? $this->media->storeImage($mobileImage, 'banners/mobile', ['mobile' => $sizes['mobile']], $actor)
            : null;

        try {
            DB::transaction(function () use ($banner, $data, $newDesktop, $newMobile) {
                if ($newDesktop !== null) {
                    $data['desktop_media_id'] = $newDesktop->id;
                }
                if ($newMobile !== null) {
                    $data['mobile_media_id'] = $newMobile->id;
                }
                $banner->update($data);
            });
        } catch (\Throwable $e) {
            $this->media->deleteAssetIfUnreferenced($newDesktop);
            $this->media->deleteAssetIfUnreferenced($newMobile);

            throw $e;
        }

        if ($newDesktop !== null) {
            $this->media->deleteAssetIfUnreferenced($oldDesktop);
        }
        if ($newMobile !== null) {
            $this->media->deleteAssetIfUnreferenced($oldMobile);
        }

        return $banner->refresh()->load(['desktopMedia', 'mobileMedia']);
    }

    public function archive(Banner $banner): void
    {
        $banner->delete();
    }

    public function restore(int $bannerId): Banner
    {
        $banner = Banner::withTrashed()->findOrFail($bannerId);
        $banner->restore();

        return $banner;
    }

    /**
     * @param  array<int, int|string>  $orderedIds
     */
    public function reorder(array $orderedIds): void
    {
        DB::transaction(function () use ($orderedIds) {
            foreach (array_values($orderedIds) as $index => $id) {
                Banner::whereKey((int) $id)->update(['sort_order' => $index]);
            }
        });
    }
}
