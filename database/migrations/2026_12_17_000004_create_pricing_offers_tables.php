<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offers', function (Blueprint $table) {
            $table->id();
            $table->string('name_ar', 160);
            $table->string('name_en', 160);
            $table->string('name_he', 160);
            $table->string('collection_type', 24)->default('offer')->index();
            $table->string('scope_type', 24)->index();
            $table->json('scope_product_types')->nullable();

            $table->boolean('retail_enabled')->default(false);
            $table->string('retail_method', 16)->nullable();
            $table->unsignedBigInteger('retail_value')->nullable();
            $table->boolean('retail_active')->default(true);
            $table->timestamp('retail_starts_at')->nullable()->index();
            $table->timestamp('retail_ends_at')->nullable()->index();

            $table->boolean('wholesale_enabled')->default(false);
            $table->string('wholesale_method', 16)->nullable();
            $table->unsignedBigInteger('wholesale_value')->nullable();
            $table->boolean('wholesale_active')->default(true);
            $table->timestamp('wholesale_starts_at')->nullable()->index();
            $table->timestamp('wholesale_ends_at')->nullable()->index();

            $table->string('status', 24)->default('active')->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('offer_category', function (Blueprint $table) {
            $table->foreignId('offer_id')->constrained('offers')->cascadeOnDelete();
            $table->foreignId('category_id')->constrained('categories')->cascadeOnDelete();
            $table->primary(['offer_id', 'category_id']);
        });

        Schema::create('offer_brand', function (Blueprint $table) {
            $table->foreignId('offer_id')->constrained('offers')->cascadeOnDelete();
            $table->foreignId('brand_id')->constrained('brands')->cascadeOnDelete();
            $table->primary(['offer_id', 'brand_id']);
        });

        Schema::create('offer_product', function (Blueprint $table) {
            $table->foreignId('offer_id')->constrained('offers')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->primary(['offer_id', 'product_id']);
        });

        Schema::create('offer_variant', function (Blueprint $table) {
            $table->foreignId('offer_id')->constrained('offers')->cascadeOnDelete();
            $table->foreignId('variant_id')->constrained('product_variants')->cascadeOnDelete();
            $table->primary(['offer_id', 'variant_id']);
        });

        Schema::create('offer_variant_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('variant_id')->constrained('product_variants')->cascadeOnDelete();
            $table->string('audience', 16);
            $table->foreignId('offer_id')->constrained('offers')->cascadeOnDelete();
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedTinyInteger('active_slot')
                ->virtualAs('CASE WHEN is_active = 1 THEN 1 ELSE NULL END');
            $table->foreignId('replaced_by_offer_id')->nullable()->constrained('offers')->nullOnDelete();
            $table->timestamp('replaced_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['variant_id', 'audience', 'active_slot'], 'offer_alloc_active_unique');
            $table->index(['variant_id', 'audience', 'is_active'], 'offer_alloc_lookup_idx');
        });

        Schema::create('pricing_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 40)->index();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->foreignId('offer_id')->nullable()->constrained('offers')->nullOnDelete();
            $table->json('changes');
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        throw new LogicException('Restore an approved backup to reverse the pricing and offers migration.');
    }
};
