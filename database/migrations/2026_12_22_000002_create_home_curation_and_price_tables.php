<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('home_curated_items', function (Blueprint $table) {
            $table->id();
            $table->string('section_key', 40);
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->unsignedInteger('sort_order')->default(0);
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['section_key', 'product_id'], 'home_curated_unique');
            $table->index(['section_key', 'sort_order', 'id'], 'home_curated_order_idx');
        });

        Schema::create('home_price_filters', function (Blueprint $table) {
            $table->id();
            $table->string('market', 16)->default('PS');
            $table->unsignedBigInteger('threshold_agorot');
            $table->string('label_ar', 100)->nullable();
            $table->string('label_en', 100)->nullable();
            $table->string('label_he', 100)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['market', 'threshold_agorot'], 'home_price_market_threshold_unique');
            $table->index(['market', 'is_active', 'sort_order', 'id'], 'home_price_active_order_idx');
        });

        Schema::create('home_section_configs', function (Blueprint $table) {
            $table->string('key', 64)->primary();
            $table->boolean('is_enabled')->default(true);
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('home_curation_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('section', 40)->index();
            $table->string('action', 64);
            $table->json('payload');
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('home_curation_audits');
        Schema::dropIfExists('home_section_configs');
        Schema::dropIfExists('home_price_filters');
        Schema::dropIfExists('home_curated_items');
    }
};
