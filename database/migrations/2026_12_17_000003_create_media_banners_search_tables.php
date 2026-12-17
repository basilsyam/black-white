<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_assets', function (Blueprint $table) {
            $table->id();
            $table->string('disk', 32);
            $table->string('original_filename', 255);
            $table->string('mime_type', 64);
            $table->unsignedBigInteger('size_bytes');
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->json('variants');
            $table->string('checksum', 64)->nullable()->index();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('product_images', function (Blueprint $table) {
            $table->foreignId('media_asset_id')->nullable()->after('variant_id')->constrained('media_assets')->nullOnDelete();
            $table->unsignedInteger('width')->nullable()->after('path');
            $table->unsignedInteger('height')->nullable()->after('width');
        });

        Schema::create('banners', function (Blueprint $table) {
            $table->id();
            $table->foreignId('desktop_media_id')->constrained('media_assets')->restrictOnDelete();
            $table->foreignId('mobile_media_id')->nullable()->constrained('media_assets')->nullOnDelete();
            $table->string('title_ar', 160)->nullable();
            $table->string('title_en', 160)->nullable();
            $table->string('title_he', 160)->nullable();
            $table->text('description_ar')->nullable();
            $table->text('description_en')->nullable();
            $table->text('description_he')->nullable();
            $table->string('button_text_ar', 80)->nullable();
            $table->string('button_text_en', 80)->nullable();
            $table->string('button_text_he', 80)->nullable();
            $table->string('destination_type', 24)->default('none');
            $table->string('destination_value', 500)->nullable();
            $table->integer('sort_order')->default(0)->index();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamp('starts_at')->nullable()->index();
            $table->timestamp('ends_at')->nullable()->index();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('search_suggestions', function (Blueprint $table) {
            $table->id();
            $table->string('term_ar', 160);
            $table->string('term_en', 160);
            $table->string('term_he', 160);
            $table->string('target_type', 24)->default('keyword');
            $table->unsignedBigInteger('target_id')->nullable();
            $table->integer('sort_order')->default(0)->index();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::table('products', function (Blueprint $table) {
            $table->index('name_ar');
            $table->index('name_en');
            $table->index('name_he');
        });
    }

    public function down(): void
    {
        throw new LogicException('Restore an approved backup to reverse the media, banners, and search migration.');
    }
};
