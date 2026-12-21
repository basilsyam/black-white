<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Offer;
use App\Models\Product;
use App\Models\User;
use App\Services\CatalogService;
use App\Services\HomePicksService;
use App\Services\HomePriceFilterService;
use App\Services\MediaService;
use App\Services\OfferService;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;

class HomeDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new \RuntimeException('HomeDemoSeeder can only run in local environment.');
        }

        $owner = User::where('account_type', 'owner')->first()
            ?? User::firstOrCreate(
                ['username' => 'demo_owner'],
                ['name' => 'Demo Owner', 'password' => bcrypt('DemoOwner#2026!Local'), 'account_type' => 'owner', 'active' => true]
            );

        $brands = [
            'bw' => Brand::firstOrCreate(['internal_code' => 'DEMO-BR-BW'], [
                'name_ar' => 'BLACK & WHITE', 'name_en' => 'BLACK & WHITE', 'name_he' => 'BLACK & WHITE',
                'slug_ar' => 'demo-bw-ar', 'slug_en' => 'demo-bw-en', 'slug_he' => 'demo-bw-he',
                'is_visible' => true, 'sort_order' => 1,
            ]),
            'dior' => Brand::firstOrCreate(['internal_code' => 'DEMO-BR-DIOR'], [
                'name_ar' => 'ديور', 'name_en' => 'Dior', 'name_he' => 'דיור',
                'slug_ar' => 'demo-dior-ar', 'slug_en' => 'demo-dior-en', 'slug_he' => 'demo-dior-he',
                'is_visible' => true, 'sort_order' => 2,
            ]),
            'amouage' => Brand::firstOrCreate(['internal_code' => 'DEMO-BR-AMOUAGE'], [
                'name_ar' => 'أمواج', 'name_en' => 'Amouage', 'name_he' => 'אמואג׳',
                'slug_ar' => 'demo-amouage-ar', 'slug_en' => 'demo-amouage-en', 'slug_he' => 'demo-amouage-he',
                'is_visible' => true, 'sort_order' => 3,
            ]),
        ];

        $categories = [
            'perfume' => Category::firstOrCreate(['internal_code' => 'DEMO-CAT-PERFUME'], [
                'name_ar' => 'العطور', 'name_en' => 'Perfumes', 'name_he' => 'בשמים',
                'slug_ar' => 'demo-perfumes-ar', 'slug_en' => 'demo-perfumes-en', 'slug_he' => 'demo-perfumes-he',
                'is_visible' => true, 'sort_order' => 1,
            ]),
            'bakhoor' => Category::firstOrCreate(['internal_code' => 'DEMO-CAT-BAKHOOR'], [
                'name_ar' => 'البخور', 'name_en' => 'Bakhoor', 'name_he' => 'קטורת',
                'slug_ar' => 'demo-bakhoor-ar', 'slug_en' => 'demo-bakhoor-en', 'slug_he' => 'demo-bakhoor-he',
                'is_visible' => true, 'sort_order' => 2,
            ]),
            'gift_box' => Category::firstOrCreate(['internal_code' => 'DEMO-CAT-BOX'], [
                'name_ar' => 'صناديق الهدايا', 'name_en' => 'Gift Boxes', 'name_he' => 'מארזי מתנה',
                'slug_ar' => 'demo-boxes-ar', 'slug_en' => 'demo-boxes-en', 'slug_he' => 'demo-boxes-he',
                'is_visible' => true, 'sort_order' => 3,
            ]),
        ];

        $media = app(MediaService::class);
        $assets = [];
        foreach (['perfume', 'bakhoor', 'gift_box'] as $type) {
            $path = public_path("media/demo/{$type}.webp");
            $assets[$type] = $media->storeImage(
                new UploadedFile($path, "{$type}.webp", 'image/webp', null, true),
                'demo-home',
                ['card' => 400, 'detail' => 800, 'gallery' => 800],
                $owner
            );
        }

        $catalog = app(CatalogService::class);
        $createdIds = [];
        $offerTargets = [];
        $picksTargets = [];

        $seedProduct = function (
            string $code,
            string $type,
            ?string $gender,
            string $nameAr,
            string $nameEn,
            string $nameHe,
            Brand $brand,
            int $priceSmall,
            int $priceLarge,
            bool $featuredHome = false
        ) use ($catalog, $categories, $assets, &$createdIds): Product {
            $existing = Product::where('internal_code', $code)->first();
            if ($existing) {
                if ($type === 'gift_box') {
                    // Repair only the preview variants created by an older run.
                    $existing->variants()->where('sku', $code.'-V1')
                        ->where('label_ar', 'كلاسيك')
                        ->update(['label_ar' => 'صندوق', 'label_en' => 'Box', 'label_he' => 'מארז']);
                    $existing->variants()->where('sku', $code.'-V2')
                        ->where('label_ar', 'فاخر')
                        ->update(['label_ar' => 'صندوق', 'label_en' => 'Box', 'label_he' => 'מארז', 'is_active' => false]);
                }
                $createdIds[] = $existing->id;

                return $existing;
            }

            $unitAr = $type === 'bakhoor' ? 'جم' : ($type === 'gift_box' ? 'طقم' : 'مل');
            $unitEn = $type === 'bakhoor' ? 'g' : ($type === 'gift_box' ? 'Set' : 'ml');
            $unitHe = $type === 'bakhoor' ? 'גרם' : ($type === 'gift_box' ? 'מארז' : 'מ"ל');

            $v1Label = $type === 'gift_box' ? ['صندوق', 'Box', 'מארז'] : ["50 {$unitAr}", "50 {$unitEn}", "50 {$unitHe}"];
            $v2Label = ["100 {$unitAr}", "100 {$unitEn}", "100 {$unitHe}"];

            $product = $catalog->createProduct([
                'internal_code' => $code,
                'product_type' => $type,
                'perfume_gender' => $gender,
                'brand_id' => $brand->id,
                'category_ids' => [$categories[$type]->id],
                'name_ar' => $nameAr,
                'name_en' => $nameEn,
                'name_he' => $nameHe,
                'slug_ar' => strtolower($code).'-ar',
                'slug_en' => strtolower($code).'-en',
                'slug_he' => strtolower($code).'-he',
                'publication_status' => 'published',
                'published_at' => now()->subDay(),
                'is_featured_home' => $featuredHome,
                'stock_display_mode' => 'available_label',
                'variants' => [
                    [
                        'sku' => $code.'-V1',
                        'label_ar' => $v1Label[0],
                        'label_en' => $v1Label[1],
                        'label_he' => $v1Label[2],
                        'retail_price' => number_format($priceSmall, 2, '.', ''),
                        'wholesale_price' => number_format(max(20, (int) round($priceSmall * 0.7)), 2, '.', ''),
                        'is_active' => true,
                    ],
                    ...($type === 'gift_box' ? [] : [[
                        'sku' => $code.'-V2',
                        'label_ar' => $v2Label[0],
                        'label_en' => $v2Label[1],
                        'label_he' => $v2Label[2],
                        'retail_price' => number_format($priceLarge, 2, '.', ''),
                        'wholesale_price' => number_format(max(30, (int) round($priceLarge * 0.7)), 2, '.', ''),
                        'is_active' => true,
                    ]]),
                ],
            ]);

            $product->variants()->update(['stock_quantity' => 25]);
            $product->images()->create([
                'media_asset_id' => $assets[$type]->id,
                'path' => 'demo-home',
                'width' => 400,
                'height' => 400,
                'alt_ar' => $nameAr,
                'alt_en' => $nameEn,
                'alt_he' => $nameHe,
                'is_primary' => true,
            ]);

            $createdIds[] = $product->id;

            return $product;
        };

        // 14 Men perfumes (tests F09 pagination + F10 price brackets)
        $menPrices = [89, 119, 139, 149, 169, 189, 219, 239, 269, 299, 329, 379, 419, 459];
        foreach ($menPrices as $i => $price) {
            $n = $i + 1;
            $brand = [$brands['dior'], $brands['bw'], $brands['amouage']][$i % 3];
            $p = $seedProduct(
                "DEMO-MEN-{$n}",
                'perfume',
                'men',
                "عطر رجالي فاخر {$n}",
                "Men Signature Scent {$n}",
                "בושם גברים יוקרתי {$n}",
                $brand,
                $price,
                $price + 70
            );
            if ($i < 4) {
                $offerTargets[] = $p->id;
            }
            if ($i < 6) {
                $picksTargets[] = $p->id;
            }
        }

        // 8 Women perfumes
        $womenPrices = [99, 129, 159, 199, 229, 279, 319, 389];
        foreach ($womenPrices as $i => $price) {
            $n = $i + 1;
            $brand = [$brands['bw'], $brands['dior'], $brands['amouage']][$i % 3];
            $p = $seedProduct(
                "DEMO-WMN-{$n}",
                'perfume',
                'women',
                "عطر نسائي ناعم {$n}",
                "Women Velvet Bloom {$n}",
                "בושם נשים אלגנטי {$n}",
                $brand,
                $price,
                $price + 65
            );
            if ($i < 2) {
                $picksTargets[] = $p->id;
            }
        }

        // 8 Unisex perfumes
        $unisexPrices = [110, 145, 175, 205, 245, 285, 335, 395];
        foreach ($unisexPrices as $i => $price) {
            $n = $i + 1;
            $brand = [$brands['amouage'], $brands['bw'], $brands['dior']][$i % 3];
            $p = $seedProduct(
                "DEMO-UNI-{$n}",
                'perfume',
                'unisex',
                "عطر عود للجنسين {$n}",
                "Unisex Oud Elixir {$n}",
                "בושם יוניסקס עוד {$n}",
                $brand,
                $price,
                $price + 80
            );
            if ($i < 2) {
                $picksTargets[] = $p->id;
            }
        }

        // 6 Gift Boxes
        $boxPrices = [129, 189, 239, 289, 349, 449];
        foreach ($boxPrices as $i => $price) {
            $n = $i + 1;
            $p = $seedProduct(
                "DEMO-BOX-{$n}",
                'gift_box',
                null,
                "صندوق هدايا ملكي {$n}",
                "Royal Gift Box {$n}",
                "מארז מתנה מלכותי {$n}",
                $brands['bw'],
                $price,
                $price + 90,
                true
            );
            if ($i < 2) {
                $offerTargets[] = $p->id;
                $picksTargets[] = $p->id;
            }
        }

        // 6 Bakhoor
        $bakhoorPrices = [69, 95, 125, 149, 185, 229];
        foreach ($bakhoorPrices as $i => $price) {
            $n = $i + 1;
            $p = $seedProduct(
                "DEMO-BKH-{$n}",
                'bakhoor',
                null,
                "بخور عود فاخر {$n}",
                "Luxury Oud Bakhoor {$n}",
                "קטורת עוד יוקרתית {$n}",
                $brands['bw'],
                $price,
                $price + 55,
                true
            );
            if ($i < 2) {
                $offerTargets[] = $p->id;
                $picksTargets[] = $p->id;
            }
        }

        // F08 Black & White Picks (14 mixed products)
        app(HomePicksService::class)->addProducts($owner, $picksTargets);

        // F10 Shop by Price default brackets (150, 250, 350 ₪)
        app(HomePriceFilterService::class)->ensureDefaults();

        // F07.1 Active Home Offer (15% off on 8 mixed products)
        if (! Offer::where('name_en', 'Demo Home Offer 15%')->exists() && $offerTargets !== []) {
            app(OfferService::class)->createOffer($owner, [
                'name_ar' => 'عرض الصفحة الرئيسية 15%',
                'name_en' => 'Demo Home Offer 15%',
                'name_he' => 'מבצע דף הבית 15%',
                'scope_type' => 'products',
                'product_ids' => $offerTargets,
                'retail_enabled' => true,
                'retail_method' => 'percentage',
                'retail_value' => 1500,
                'retail_ends_at' => now()->addDays(7),
                'placement' => 'home_and_offers',
                'status' => 'active',
            ]);
        }
    }
}
