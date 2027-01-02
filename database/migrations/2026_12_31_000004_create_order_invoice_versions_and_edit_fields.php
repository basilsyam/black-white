<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedBigInteger('manual_discount_agorot')->default(0)->after('merchandise_coupon_discount_agorot');
            $table->text('manual_discount_reason')->nullable()->after('manual_discount_agorot');
            $table->boolean('delivery_fee_overridden')->default(false)->after('delivery_fee_agorot');
            $table->text('delivery_fee_override_reason')->nullable()->after('delivery_fee_overridden');
            $table->timestamp('last_edited_at')->nullable()->after('submitted_at');
            $table->foreignId('last_edited_by')->nullable()->after('last_edited_at');

            $table->foreign('last_edited_by', 'orders_last_edited_by_fk')->references('id')->on('users')->nullOnDelete();
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->string('gift_exception_type', 40)->nullable()->after('promotional_offer_snapshot');
            $table->text('gift_exception_reason')->nullable()->after('gift_exception_type');
            $table->foreignId('gift_exception_by')->nullable()->after('gift_exception_reason');

            $table->foreign('gift_exception_by', 'order_items_gift_exc_by_fk')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('order_invoice_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->unsignedInteger('version_number');
            $table->foreignId('actor_id')->nullable();
            $table->boolean('is_post_fulfillment')->default(false);
            $table->text('reason');
            $table->text('internal_note')->nullable();
            $table->string('status_before', 40);
            $table->string('status_after', 40);
            $table->unsignedBigInteger('previous_total_agorot');
            $table->unsignedBigInteger('new_total_agorot');
            $table->bigInteger('financial_diff_agorot');
            $table->json('before_snapshot');
            $table->json('after_snapshot');
            $table->json('inventory_changes')->nullable();
            $table->json('offer_gift_changes')->nullable();
            $table->string('idempotency_key', 100)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['order_id', 'version_number'], 'oiv_order_version_unique');
            $table->unique(['order_id', 'idempotency_key'], 'oiv_order_idem_unique');
            $table->index(['order_id', 'created_at'], 'oiv_order_created_idx');
            $table->foreign('actor_id', 'oiv_actor_fk')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_invoice_versions');

        Schema::table('order_items', function (Blueprint $table) {
            $table->dropForeign('order_items_gift_exc_by_fk');
            $table->dropColumn(['gift_exception_type', 'gift_exception_reason', 'gift_exception_by']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropForeign('orders_last_edited_by_fk');
            $table->dropColumn([
                'manual_discount_agorot',
                'manual_discount_reason',
                'delivery_fee_overridden',
                'delivery_fee_override_reason',
                'last_edited_at',
                'last_edited_by',
            ]);
        });
    }
};
