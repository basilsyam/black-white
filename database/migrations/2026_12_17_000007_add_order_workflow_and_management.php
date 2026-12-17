<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_statuses', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->boolean('is_core')->default(false);
            $table->string('fulfillment_semantics', 24)->default('follow_up')->index();
            $table->string('name_ar', 160);
            $table->string('name_en', 160);
            $table->string('name_he', 160);
            $table->integer('sort_order')->default(0)->index();
            $table->boolean('is_visible')->default(true)->index();
            $table->timestamps();
            $table->softDeletes();
        });

        DB::table('order_statuses')->insert([
            ['code' => 'new', 'is_core' => true, 'fulfillment_semantics' => 'pending', 'name_ar' => 'جديد / بانتظار التواصل', 'name_en' => 'New / Awaiting Contact', 'name_he' => 'חדש / ממתין ליצירת קשר', 'sort_order' => 10, 'is_visible' => true, 'created_at' => now(), 'updated_at' => now()],
            ['code' => 'contacted', 'is_core' => false, 'fulfillment_semantics' => 'follow_up', 'name_ar' => 'تم التواصل', 'name_en' => 'Contacted', 'name_he' => 'נוצר קשר', 'sort_order' => 20, 'is_visible' => true, 'created_at' => now(), 'updated_at' => now()],
            ['code' => 'awaiting_response', 'is_core' => false, 'fulfillment_semantics' => 'follow_up', 'name_ar' => 'بانتظار رد العميل', 'name_en' => 'Awaiting Customer Response', 'name_he' => 'ממתין לתגובת לקוח', 'sort_order' => 30, 'is_visible' => true, 'created_at' => now(), 'updated_at' => now()],
            ['code' => 'no_agreement', 'is_core' => true, 'fulfillment_semantics' => 'no_agreement', 'name_ar' => 'لم يتم الاتفاق', 'name_en' => 'No Agreement', 'name_he' => 'לא הושגה הסכמה', 'sort_order' => 40, 'is_visible' => true, 'created_at' => now(), 'updated_at' => now()],
            ['code' => 'confirmed', 'is_core' => true, 'fulfillment_semantics' => 'confirmed', 'name_ar' => 'مؤكد', 'name_en' => 'Confirmed', 'name_he' => 'מאושר', 'sort_order' => 50, 'is_visible' => true, 'created_at' => now(), 'updated_at' => now()],
            ['code' => 'preparing', 'is_core' => false, 'fulfillment_semantics' => 'confirmed', 'name_ar' => 'قيد التجهيز', 'name_en' => 'Preparing', 'name_he' => 'בהכנה', 'sort_order' => 60, 'is_visible' => true, 'created_at' => now(), 'updated_at' => now()],
            ['code' => 'out_for_delivery', 'is_core' => false, 'fulfillment_semantics' => 'confirmed', 'name_ar' => 'خرج للتوصيل', 'name_en' => 'Out for Delivery', 'name_he' => 'יצא למשלוח', 'sort_order' => 70, 'is_visible' => true, 'created_at' => now(), 'updated_at' => now()],
            ['code' => 'delivered', 'is_core' => true, 'fulfillment_semantics' => 'delivered', 'name_ar' => 'تم التسليم', 'name_en' => 'Delivered', 'name_he' => 'נמסר', 'sort_order' => 80, 'is_visible' => true, 'created_at' => now(), 'updated_at' => now()],
            ['code' => 'canceled', 'is_core' => true, 'fulfillment_semantics' => 'canceled', 'name_ar' => 'ملغي', 'name_en' => 'Canceled', 'name_he' => 'בוטל', 'sort_order' => 90, 'is_visible' => true, 'created_at' => now(), 'updated_at' => now()],
        ]);

        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedInteger('version')->default(1)->after('status');
            $table->foreignId('responsible_employee_id')->nullable()->after('version')->constrained('users')->nullOnDelete();
            $table->foreignId('confirmed_by')->nullable()->after('responsible_employee_id')->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable()->after('confirmed_by');
            $table->foreignId('canceled_by')->nullable()->after('confirmed_at')->constrained('users')->nullOnDelete();
            $table->timestamp('canceled_at')->nullable()->after('canceled_by');
            $table->text('cancellation_reason')->nullable()->after('canceled_at');
            $table->timestamp('delivered_at')->nullable()->after('cancellation_reason');
            $table->string('contact_status', 32)->nullable()->after('delivered_at');
            $table->timestamp('last_contacted_at')->nullable()->after('contact_status');
            $table->foreignId('last_contacted_by')->nullable()->after('last_contacted_at')->constrained('users')->nullOnDelete();
            $table->boolean('needs_attention')->default(false)->index()->after('last_contacted_by');
            $table->string('attention_reason', 255)->nullable()->after('needs_attention');
            $table->boolean('requires_financial_review')->default(false)->index()->after('attention_reason');
            $table->text('financial_review_reason')->nullable()->after('requires_financial_review');
            $table->foreignId('financial_review_requested_by')->nullable()->after('financial_review_reason')->constrained('users')->nullOnDelete();
            $table->timestamp('financial_review_requested_at')->nullable()->after('financial_review_requested_by');
            $table->unsignedBigInteger('paid_amount_agorot')->default(0)->after('final_total_agorot');
            $table->unsignedBigInteger('refunded_amount_agorot')->default(0)->after('paid_amount_agorot');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->unsignedInteger('confirmed_quantity')->default(0)->after('quantity');
            $table->boolean('is_manual_price')->default(false)->after('final_unit_price_agorot');
            $table->unsignedBigInteger('previous_unit_price_agorot')->nullable()->after('is_manual_price');
            $table->string('manual_price_reason', 255)->nullable()->after('previous_unit_price_agorot');
            $table->foreignId('manual_price_by')->nullable()->after('manual_price_reason')->constrained('users')->nullOnDelete();
            $table->timestamp('manual_price_at')->nullable()->after('manual_price_by');
        });

        Schema::table('inventory_movements', function (Blueprint $table) {
            $table->foreignId('order_id')->nullable()->after('variant_id')->constrained('orders')->nullOnDelete();
            $table->foreignId('order_item_id')->nullable()->after('order_id')->constrained('order_items')->nullOnDelete();
        });

        Schema::create('order_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('note');
            $table->text('previous_note')->nullable();
            $table->foreignId('edited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('edited_at')->nullable();
            $table->timestamps();
        });

        Schema::table('order_histories', function (Blueprint $table) {
            $table->string('status_label', 160)->nullable()->after('status');
            $table->text('reason')->nullable()->after('changes');
            $table->unsignedInteger('order_revision')->nullable()->after('reason');
            $table->string('operation_reference', 100)->nullable()->after('order_revision');
        });

        Schema::create('order_workflow_operations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->string('operation_type', 40);
            $table->string('idempotency_key', 100);
            $table->string('payload_hash', 64);
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('result_payload')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['order_id', 'operation_type', 'idempotency_key'], 'order_workflow_ops_unique');
        });
    }

    public function down(): void
    {
        throw new LogicException('Restore an approved backup to reverse the order workflow migration.');
    }
};
