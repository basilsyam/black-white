<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_return_inquiries', function (Blueprint $table) {
            $table->string('reason_category', 30)->default('change_of_mind')->after('request_type');
            $table->boolean('unopened_confirmed')->default(false)->after('description');
            $table->string('shipping_bearer', 20)->default('customer')->after('unopened_confirmed');
            $table->boolean('gift_return_required')->default(false)->after('shipping_bearer');
            $table->boolean('gift_requires_manual_review')->default(false)->after('gift_return_required');
            $table->text('gift_handling_note')->nullable()->after('gift_requires_manual_review');
            $table->unsignedBigInteger('agreed_refund_amount_agorot')->nullable()->after('gift_handling_note');
            $table->foreignId('refund_review_id')->nullable()->after('agreed_refund_amount_agorot');
            $table->timestamp('received_at')->nullable()->after('decided_at');
            $table->foreignId('received_by')->nullable()->after('received_at');
            $table->timestamp('inspected_at')->nullable()->after('received_by');
            $table->foreignId('inspected_by')->nullable()->after('inspected_at');
            $table->text('inspection_notes')->nullable()->after('inspected_by');
            $table->string('inspection_idempotency_key', 100)->nullable()->after('inspection_notes');
            $table->string('inspection_payload_hash', 64)->nullable()->after('inspection_idempotency_key');

            $table->foreign('refund_review_id', 'ori_refund_review_fk')->references('id')->on('refund_reviews')->nullOnDelete();
            $table->foreign('received_by', 'ori_received_by_fk')->references('id')->on('users')->nullOnDelete();
            $table->foreign('inspected_by', 'ori_inspected_by_fk')->references('id')->on('users')->nullOnDelete();
        });

        Schema::table('order_return_inquiry_items', function (Blueprint $table) {
            $table->unsignedInteger('received_quantity')->default(0)->after('quantity');
            $table->unsignedInteger('resalable_quantity')->default(0)->after('received_quantity');
            $table->unsignedInteger('damaged_quantity')->default(0)->after('resalable_quantity');
            $table->string('inspection_disposition', 30)->nullable()->after('damaged_quantity');
            $table->text('inspection_notes')->nullable()->after('inspection_disposition');
            $table->foreignId('replacement_variant_id')->nullable()->after('inspection_notes');
            $table->unsignedInteger('replacement_quantity')->default(0)->after('replacement_variant_id');
            $table->string('replacement_status', 40)->nullable()->after('replacement_quantity');
            $table->text('replacement_notes')->nullable()->after('replacement_status');
            $table->timestamp('replacement_fulfilled_at')->nullable()->after('replacement_notes');
            $table->foreignId('replacement_fulfilled_by')->nullable()->after('replacement_fulfilled_at');
            $table->string('replacement_idempotency_key', 100)->nullable()->after('replacement_fulfilled_by');

            $table->foreign('replacement_variant_id', 'orii_rep_variant_fk')->references('id')->on('product_variants')->nullOnDelete();
            $table->foreign('replacement_fulfilled_by', 'orii_rep_actor_fk')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('order_return_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inquiry_id');
            $table->foreignId('actor_id')->nullable();
            $table->string('action', 40)->index('ora_action_idx');
            $table->json('details')->nullable();
            $table->text('reason')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('inquiry_id', 'ora_inquiry_fk')->references('id')->on('order_return_inquiries')->cascadeOnDelete();
            $table->foreign('actor_id', 'ora_actor_fk')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_return_audits');

        Schema::table('order_return_inquiry_items', function (Blueprint $table) {
            $table->dropForeign('orii_rep_actor_fk');
            $table->dropForeign('orii_rep_variant_fk');
            $table->dropColumn([
                'received_quantity',
                'resalable_quantity',
                'damaged_quantity',
                'inspection_disposition',
                'inspection_notes',
                'replacement_variant_id',
                'replacement_quantity',
                'replacement_status',
                'replacement_notes',
                'replacement_fulfilled_at',
                'replacement_fulfilled_by',
                'replacement_idempotency_key',
            ]);
        });

        Schema::table('order_return_inquiries', function (Blueprint $table) {
            $table->dropForeign('ori_inspected_by_fk');
            $table->dropForeign('ori_received_by_fk');
            $table->dropForeign('ori_refund_review_fk');
            $table->dropColumn([
                'reason_category',
                'unopened_confirmed',
                'shipping_bearer',
                'gift_return_required',
                'gift_requires_manual_review',
                'gift_handling_note',
                'agreed_refund_amount_agorot',
                'refund_review_id',
                'received_at',
                'received_by',
                'inspected_at',
                'inspected_by',
                'inspection_notes',
                'inspection_idempotency_key',
                'inspection_payload_hash',
            ]);
        });
    }
};
