<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('name', 160);
            $table->text('description_ar')->nullable();
            $table->text('description_en')->nullable();
            $table->text('description_he')->nullable();
            $table->string('type', 16)->index();
            $table->string('audience', 16)->index();
            $table->string('retail_method', 24)->nullable();
            $table->unsignedBigInteger('retail_value')->nullable();
            $table->string('wholesale_method', 24)->nullable();
            $table->unsignedBigInteger('wholesale_value')->nullable();
            $table->string('scope_type', 24)->index();
            $table->json('scope_product_types')->nullable();
            $table->json('scope_regions')->nullable();
            $table->timestamp('starts_at')->nullable()->index();
            $table->timestamp('ends_at')->nullable()->index();
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedInteger('per_phone_limit')->nullable();
            $table->unsignedBigInteger('minimum_merchandise_agorot')->nullable();
            $table->string('status', 16)->default('active')->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
        });

        Schema::create('coupon_product', function (Blueprint $table) {
            $table->foreignId('coupon_id')->constrained('coupons')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->primary(['coupon_id', 'product_id']);
        });

        Schema::create('coupon_category', function (Blueprint $table) {
            $table->foreignId('coupon_id')->constrained('coupons')->cascadeOnDelete();
            $table->foreignId('category_id')->constrained('categories')->cascadeOnDelete();
            $table->primary(['coupon_id', 'category_id']);
        });

        Schema::create('coupon_reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coupon_id')->constrained('coupons')->cascadeOnDelete();
            $table->string('order_reference', 128);
            $table->string('phone_normalized', 32)->nullable()->index();
            $table->foreignId('account_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('state', 16)->default('reserved')->index();
            $table->json('snapshot');
            $table->timestamp('reserved_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->string('release_reason', 64)->nullable();
            $table->timestamps();

            $table->unique(['coupon_id', 'order_reference'], 'coupon_reservation_order_unique');
            $table->index(['coupon_id', 'state'], 'coupon_reservation_state_idx');
            $table->index(['coupon_id', 'phone_normalized', 'state'], 'coupon_phone_state_idx');
        });

        Schema::create('coupon_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('coupon_id')->nullable()->constrained('coupons')->nullOnDelete();
            $table->foreignId('reservation_id')->nullable()->constrained('coupon_reservations')->nullOnDelete();
            $table->string('action', 40)->index();
            $table->json('changes');
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        throw new LogicException('Restore an approved backup to reverse the coupons migration.');
    }
};
