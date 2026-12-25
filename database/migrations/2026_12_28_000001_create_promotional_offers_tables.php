<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promotional_offers', function (Blueprint $table) {
            $table->id();
            $table->string('name_ar', 160);
            $table->string('name_en', 160);
            $table->string('name_he', 160);
            $table->text('description_ar');
            $table->text('description_en');
            $table->text('description_he');

            $table->string('audience', 16)->index();
            $table->string('offer_type', 32)->index();
            $table->string('qualifying_scope', 24)->nullable()->index();
            $table->string('status', 24)->default('draft')->index();

            $table->timestamp('starts_at')->nullable()->index();
            $table->timestamp('ends_at')->nullable()->index();

            $table->json('rule_config');

            $table->unsignedInteger('max_total_uses')->nullable();
            $table->unsignedInteger('max_uses_per_customer')->nullable();
            $table->boolean('allow_with_coupons')->default(false);

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();

            $table->index(['audience', 'status', 'starts_at', 'ends_at'], 'promo_offers_audience_window_idx');
        });

        Schema::create('promotional_offer_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('promotional_offer_id')->constrained('promotional_offers')->cascadeOnDelete();
            $table->string('role', 16);
            $table->string('target_type', 16);
            $table->foreignId('category_id')->nullable()->constrained('categories')->cascadeOnDelete();
            $table->foreignId('brand_id')->nullable()->constrained('brands')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->cascadeOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['promotional_offer_id', 'role', 'target_type'], 'promo_targets_offer_role_type_idx');
        });

        Schema::create('promotional_offer_bundle_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('promotional_offer_id')->constrained('promotional_offers')->cascadeOnDelete();
            $table->string('item_type', 16);
            $table->foreignId('product_id')->nullable()->constrained('products')->cascadeOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->cascadeOnDelete();
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamp('created_at')->useCurrent();

            $table->index(['promotional_offer_id', 'sort_order'], 'promo_bundle_offer_sort_idx');
        });

        Schema::create('promotional_offer_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('promotional_offer_id')->constrained('promotional_offers')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 32)->index();
            $table->json('changes');
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('promotional_offer_audits');
        Schema::dropIfExists('promotional_offer_bundle_items');
        Schema::dropIfExists('promotional_offer_targets');
        Schema::dropIfExists('promotional_offers');
    }
};
