<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedBigInteger('promotional_offer_discount_agorot')->default(0)->after('offer_discount_agorot');
            $table->json('promotional_offers_snapshot')->nullable()->after('accepted_quote_fingerprint');
        });

        // Add supporting index on (order_id, variant_id) BEFORE dropping order_variant_unique for MariaDB FK compatibility.
        Schema::table('order_items', function (Blueprint $table) {
            $table->index(['order_id', 'variant_id'], 'order_items_order_variant_idx');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->dropUnique('order_variant_unique');
            $table->string('line_type', 24)->default('standard')->after('order_id');
            $table->foreignId('promotional_offer_id')->nullable()->after('offer_snapshot')->constrained('promotional_offers')->nullOnDelete();
            $table->unsignedBigInteger('promotional_offer_discount_agorot')->default(0)->after('promotional_offer_id');
            $table->json('promotional_offer_snapshot')->nullable()->after('promotional_offer_discount_agorot');
            $table->index(['order_id', 'line_type'], 'order_items_order_line_type_idx');
        });

        Schema::create('promotional_offer_reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('promotional_offer_id')->constrained('promotional_offers')->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->string('order_reference', 40)->index();
            $table->string('audience', 16)->index();
            $table->foreignId('account_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('phone_normalized', 32)->nullable()->index();
            $table->unsignedInteger('uses_count')->default(1);
            $table->unsignedBigInteger('discount_agorot')->default(0);
            $table->unsignedInteger('gift_quantity')->default(0);
            $table->string('state', 24)->default('reserved')->index();
            $table->json('snapshot');
            $table->timestamp('reserved_at')->useCurrent();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->string('release_reason', 255)->nullable();
            $table->timestamps();

            $table->unique(['promotional_offer_id', 'order_reference'], 'promo_offer_order_ref_unique');
            $table->index(['promotional_offer_id', 'state'], 'promo_res_offer_state_idx');
            $table->index(['promotional_offer_id', 'account_id', 'state'], 'promo_res_offer_account_state_idx');
            $table->index(['promotional_offer_id', 'phone_normalized', 'state'], 'promo_res_offer_phone_state_idx');
        });

        Schema::create('promotional_offer_reservation_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('promotional_offer_id');
            $table->foreignId('reservation_id')->nullable();
            $table->foreignId('actor_id')->nullable();
            $table->string('action', 40)->index('po_res_audits_action_idx');
            $table->json('changes');
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('promotional_offer_id', 'po_res_audits_offer_fk')->references('id')->on('promotional_offers')->cascadeOnDelete();
            $table->foreign('reservation_id', 'po_res_audits_res_fk')->references('id')->on('promotional_offer_reservations')->nullOnDelete();
            $table->foreign('actor_id', 'po_res_audits_actor_fk')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('promotional_offer_reservation_audits');
        Schema::dropIfExists('promotional_offer_reservations');

        Schema::table('order_items', function (Blueprint $table) {
            $table->dropIndex('order_items_order_line_type_idx');
            $table->dropConstrainedForeignId('promotional_offer_id');
            $table->dropColumn(['line_type', 'promotional_offer_discount_agorot', 'promotional_offer_snapshot']);
            $table->unique(['order_id', 'variant_id'], 'order_variant_unique');
            $table->dropIndex('order_items_order_variant_idx');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['promotional_offer_discount_agorot', 'promotional_offers_snapshot']);
        });
    }
};
