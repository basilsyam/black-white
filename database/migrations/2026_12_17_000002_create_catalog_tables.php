<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('brands', function (Blueprint $table) {
            $table->id();
            $table->string('internal_code', 64)->unique();
            $table->string('name_ar', 160);
            $table->string('name_en', 160);
            $table->string('name_he', 160);
            $table->string('slug_ar', 180)->unique();
            $table->string('slug_en', 180)->unique();
            $table->string('slug_he', 180)->unique();
            $table->text('description_ar')->nullable();
            $table->text('description_en')->nullable();
            $table->text('description_he')->nullable();
            $table->string('seo_title_ar', 160)->nullable();
            $table->string('seo_title_en', 160)->nullable();
            $table->string('seo_title_he', 160)->nullable();
            $table->text('seo_description_ar')->nullable();
            $table->text('seo_description_en')->nullable();
            $table->text('seo_description_he')->nullable();
            $table->integer('sort_order')->default(0)->index();
            $table->boolean('is_visible')->default(true)->index();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->string('internal_code', 64)->unique();
            $table->string('name_ar', 160);
            $table->string('name_en', 160);
            $table->string('name_he', 160);
            $table->string('slug_ar', 180)->unique();
            $table->string('slug_en', 180)->unique();
            $table->string('slug_he', 180)->unique();
            $table->text('description_ar')->nullable();
            $table->text('description_en')->nullable();
            $table->text('description_he')->nullable();
            $table->string('seo_title_ar', 160)->nullable();
            $table->string('seo_title_en', 160)->nullable();
            $table->string('seo_title_he', 160)->nullable();
            $table->text('seo_description_ar')->nullable();
            $table->text('seo_description_en')->nullable();
            $table->text('seo_description_he')->nullable();
            $table->integer('sort_order')->default(0)->index();
            $table->boolean('is_visible')->default(true)->index();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('internal_code', 64)->unique();
            $table->string('product_type', 24)->index();
            $table->foreignId('brand_id')->nullable()->constrained('brands')->restrictOnDelete();
            $table->string('name_ar', 200);
            $table->string('name_en', 200);
            $table->string('name_he', 200);
            $table->string('slug_ar', 220)->unique();
            $table->string('slug_en', 220)->unique();
            $table->string('slug_he', 220)->unique();
            $table->text('description_ar')->nullable();
            $table->text('description_en')->nullable();
            $table->text('description_he')->nullable();
            $table->string('seo_title_ar', 160)->nullable();
            $table->string('seo_title_en', 160)->nullable();
            $table->string('seo_title_he', 160)->nullable();
            $table->text('seo_description_ar')->nullable();
            $table->text('seo_description_en')->nullable();
            $table->text('seo_description_he')->nullable();
            $table->json('specifications')->nullable();
            $table->string('publication_status', 20)->default('draft')->index();
            $table->timestamp('published_at')->nullable()->index();
            $table->integer('sort_order')->default(0)->index();
            $table->boolean('is_coming_soon')->default(false)->index();
            $table->boolean('hide_when_sold_out')->default(false);
            $table->boolean('allow_sold_out_page')->default(true);
            $table->boolean('is_new_arrival')->default(false)->index();
            $table->timestamp('new_arrival_until')->nullable()->index();
            $table->boolean('is_best_seller')->default(false)->index();
            $table->string('stock_display_mode', 24)->default('available_label');
            $table->unsignedInteger('stock_display_quantity')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('category_product', function (Blueprint $table) {
            $table->foreignId('category_id')->constrained('categories')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->primary(['category_id', 'product_id']);
        });

        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->string('sku', 80)->unique();
            $table->string('label_ar', 120);
            $table->string('label_en', 120);
            $table->string('label_he', 120);
            $table->unsignedBigInteger('retail_price_agorot');
            $table->unsignedBigInteger('wholesale_price_agorot');
            $table->unsignedInteger('stock_quantity')->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->integer('sort_order')->default(0)->index();
            $table->string('stock_display_mode', 24)->nullable();
            $table->unsignedInteger('stock_display_quantity')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('product_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->string('path', 255);
            $table->string('alt_ar', 200)->nullable();
            $table->string('alt_en', 200)->nullable();
            $table->string('alt_he', 200)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('inventory_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->unsignedInteger('previous_quantity');
            $table->integer('quantity_change');
            $table->unsignedInteger('resulting_quantity');
            $table->string('movement_type', 32)->index();
            $table->string('reason', 255);
            $table->string('idempotency_key', 100)->nullable()->unique();
            $table->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        throw new LogicException('Restore an approved backup to reverse the catalog migration.');
    }
};
