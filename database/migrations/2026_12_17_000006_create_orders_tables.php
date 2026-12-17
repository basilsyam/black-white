<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_regions', function (Blueprint $table) {
            $table->id();
            $table->string('identifier', 32)->unique();
            $table->string('name_ar', 160);
            $table->string('name_en', 160);
            $table->string('name_he', 160);
            $table->unsignedBigInteger('delivery_fee_agorot');
            $table->boolean('is_active')->default(true)->index();
            $table->integer('sort_order')->default(0)->index();
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_number', 40)->unique();
            $table->foreignId('wholesale_account_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('customer_audience', 16)->index();
            $table->string('customer_name', 160);
            $table->string('phone_normalized', 32)->index();
            $table->string('phone_display', 64);
            $table->foreignId('delivery_region_id')->constrained('delivery_regions')->restrictOnDelete();
            $table->json('delivery_region_snapshot');
            $table->string('governorate', 160);
            $table->string('street', 240);
            $table->string('building_identifier', 160);
            $table->text('additional_address')->nullable();
            $table->text('delivery_instructions')->nullable();
            $table->text('customer_notes')->nullable();
            $table->string('language', 2)->index();
            $table->string('source', 24)->default('website')->index();
            $table->string('status', 24)->default('new')->index();
            $table->string('payment_status', 24)->default('unpaid')->index();
            $table->unsignedBigInteger('original_merchandise_agorot');
            $table->unsignedBigInteger('offer_discount_agorot')->default(0);
            $table->unsignedBigInteger('merchandise_coupon_discount_agorot')->default(0);
            $table->unsignedBigInteger('delivery_fee_agorot');
            $table->unsignedBigInteger('delivery_coupon_discount_agorot')->default(0);
            $table->unsignedBigInteger('final_total_agorot');
            $table->string('currency', 3)->default('ILS');
            $table->string('accepted_quote_fingerprint', 64);
            $table->timestamp('submitted_at');
            $table->timestamps();
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->string('sku', 80);
            $table->string('product_type', 24);
            $table->string('product_name', 200);
            $table->string('variant_name', 120);
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('original_unit_price_agorot');
            $table->unsignedBigInteger('promotional_unit_price_agorot');
            $table->unsignedBigInteger('final_unit_price_agorot');
            $table->unsignedBigInteger('line_subtotal_agorot');
            $table->foreignId('offer_id')->nullable()->constrained('offers')->nullOnDelete();
            $table->json('offer_snapshot')->nullable();
            $table->foreignId('coupon_id')->nullable()->constrained('coupons')->nullOnDelete();
            $table->json('coupon_snapshot')->nullable();
            $table->unsignedBigInteger('coupon_discount_agorot')->default(0);
            $table->unsignedBigInteger('final_line_total_agorot');
            $table->string('currency', 3)->default('ILS');
            $table->timestamps();

            $table->unique(['order_id', 'variant_id'], 'order_variant_unique');
        });

        Schema::create('order_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 24);
            $table->string('action', 40);
            $table->json('changes');
            $table->timestamp('created_at');
        });

        Schema::create('order_idempotency', function (Blueprint $table) {
            $table->id();
            $table->string('scope_hash', 64);
            $table->string('idempotency_key', 100);
            $table->string('payload_hash', 64);
            $table->string('state', 16)->default('pending')->index();
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['scope_hash', 'idempotency_key'], 'order_idempotency_scope_key_unique');
            $table->unique('order_id', 'order_idempotency_order_unique');
        });

        Schema::create('notification_outbox', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->string('purpose', 40);
            $table->string('state', 16)->default('pending')->index();
            $table->json('payload');
            $table->unsignedInteger('attempt_count')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->unique(['order_id', 'purpose'], 'notification_outbox_order_purpose_unique');
        });

        DB::table('delivery_regions')->insert([
            [
                'identifier' => 'west_bank',
                'name_ar' => 'الضفة الغربية',
                'name_en' => 'West Bank',
                'name_he' => 'הגדה המערבית',
                'delivery_fee_agorot' => 2000,
                'is_active' => true,
                'sort_order' => 10,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'identifier' => 'jerusalem',
                'name_ar' => 'القدس',
                'name_en' => 'Jerusalem',
                'name_he' => 'ירושלים',
                'delivery_fee_agorot' => 3000,
                'is_active' => true,
                'sort_order' => 20,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'identifier' => 'inside_israel',
                'name_ar' => 'داخل إسرائيل',
                'name_en' => 'Inside Israel',
                'name_he' => 'בתוך ישראל',
                'delivery_fee_agorot' => 7000,
                'is_active' => true,
                'sort_order' => 30,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
    }

    public function down(): void
    {
        throw new LogicException('Restore an approved backup to reverse the order migration.');
    }
};
