<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('homepage_sections', function (Blueprint $table) {
            $table->id();
            $table->string('system_key', 40)->nullable()->unique();
            foreach (['ar', 'en', 'he'] as $locale) {
                $table->string("name_{$locale}", 160);
            }
            $table->string('source', 20)->default('manual');
            $table->string('product_type', 20)->nullable();
            $table->string('banner_mode', 20)->default('title');
            foreach (['desktop', 'tablet', 'mobile', 'dark_desktop', 'dark_tablet', 'dark_mobile'] as $device) {
                $table->foreignId("{$device}_media_id")->nullable()->constrained('media_assets')->nullOnDelete();
            }
            $table->boolean('show_title')->default(true);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('product_limit')->default(12);
            $table->string('product_sort', 20)->default('manual');
            $table->json('filters')->nullable();
            $table->integer('sort_order')->default(0);
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->timestamps();
        });
        Schema::create('homepage_section_names', function (Blueprint $table) {
            $table->id();
            $table->foreignId('section_id')->constrained('homepage_sections')->cascadeOnDelete();
            $table->string('normalized', 190)->unique();
        });
        Schema::create('homepage_section_product', function (Blueprint $table) {
            $table->foreignId('section_id')->constrained('homepage_sections')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->unsignedInteger('sort_order')->default(0);
            $table->primary(['section_id', 'product_id']);
        });
        $sections = [
            ['perfumes', 'العطور', 'Perfumes', 'בשמים', 'perfume', 30],
            ['gift_boxes', 'البوكسات', 'Gift Boxes', 'מארזים', 'gift_box', 40],
            ['bakhoor', 'البخور', 'Bakhoor', 'בכּוּר', 'bakhoor', 60],
            ['offers', 'العروض', 'Offers', 'מבצעים', null, 10],
            ['picks', 'مختارات Black & White', 'Black & White Picks', 'בחירת Black & White', null, 20],
            ['price', 'تسوّق حسب السعر', 'Shop by price', 'קנייה לפי מחיר', null, 50],
            ['promotions', 'العروض الترويجية', 'Special Promotions', 'מבצעים מיוחדים', null, 15],
        ];
        foreach ($sections as [$key, $ar, $en, $he, $type, $order]) {
            $id = DB::table('homepage_sections')->insertGetId([
                'system_key' => $key, 'name_ar' => $ar, 'name_en' => $en, 'name_he' => $he,
                'source' => $type ? 'automatic' : 'system', 'product_type' => $type,
                'banner_mode' => 'both', 'product_limit' => match ($key) {
                    'offers' => 18, 'promotions' => 6, default => 12
                },
                'sort_order' => $order, 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach (array_unique([$ar, $en, $he]) as $name) {
                DB::table('homepage_section_names')->insertOrIgnore(['section_id' => $id, 'normalized' => mb_strtolower($name)]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('homepage_section_product');
        Schema::dropIfExists('homepage_section_names');
        Schema::dropIfExists('homepage_sections');
    }
};
