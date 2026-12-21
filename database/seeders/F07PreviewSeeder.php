<?php

namespace Database\Seeders;

use App\Models\Offer;
use App\Models\Product;
use App\Models\User;
use App\Services\MediaService;
use App\Services\OfferService;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;

class F07PreviewSeeder extends Seeder
{
    public function run(): void
    {
        $database = str_replace('\\', '/', (string) config('database.connections.sqlite.database'));
        if (! app()->environment('local') || config('database.default') !== 'sqlite' || basename($database) !== 'f05-preview.sqlite') {
            throw new \RuntimeException('Demo data requires the separate local f05-preview.sqlite database.');
        }
        $this->call(F05PreviewSeeder::class);
        $password = getenv('F07_DEMO_PASSWORD');
        if (! is_string($password) || strlen($password) < 16) {
            throw new \RuntimeException('Provide a local-only F07_DEMO_PASSWORD with at least 16 characters.');
        }
        $owner = User::firstOrCreate(['username' => 'f07_preview'], ['name' => 'Demo Owner', 'password' => bcrypt($password), 'account_type' => 'owner', 'active' => true]);
        foreach (['perfume', 'bakhoor', 'gift_box'] as $type) {
            $products = Product::where('internal_code', 'like', 'PREVIEW-'.$type.'-%')->get();
            $image = $products->first()?->images()->first();
            $asset = $image?->mediaAsset;
            if (! $asset) {
                $path = public_path('media/demo/'.$type.'.webp');
                $asset = app(MediaService::class)->storeImage(new UploadedFile($path, basename($path), 'image/webp', null, true), 'demo-f07', ['card' => 400, 'detail' => 800, 'gallery' => 800], $owner);
            }
            foreach ($products as $product) {
                $product->update(['is_featured_home' => true]);
                if (! $product->images()->exists()) {
                    $product->images()->create(['media_asset_id' => $asset->id, 'path' => 'demo-f07', 'width' => 400, 'height' => 400, 'alt_ar' => 'منتج تجريبي', 'alt_en' => 'Demo product', 'alt_he' => 'מוצר לדוגמה', 'is_primary' => true]);
                }
                if ($type === 'bakhoor') {
                    $product->variants()->update(['label_ar' => '100 غ', 'label_en' => '100 g', 'label_he' => '100 גרם']);
                }
            }
            if (! Offer::where('name_en', 'Demo offer '.$type)->exists()) {
                app(OfferService::class)->createOffer($owner, [
                    'name_ar' => 'عرض تجريبي '.$type, 'name_en' => 'Demo offer '.$type, 'name_he' => 'מבצע לדוגמה '.$type,
                    'scope_type' => 'products', 'product_ids' => $products->take(6)->pluck('id')->all(),
                    'retail_enabled' => true, 'retail_method' => 'percentage', 'retail_value' => 1500,
                    'retail_ends_at' => now()->addDays(7), 'placement' => 'home_and_offers',
                ]);
            }
        }
    }
}
