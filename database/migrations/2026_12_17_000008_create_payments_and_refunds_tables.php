<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transfer_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('internal_name', 160);
            $table->string('bank_name', 160);
            $table->string('account_holder', 160);
            $table->string('account_number', 120);
            $table->string('iban', 64)->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->integer('sort_order')->default(0)->index();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedInteger('financial_version')->default(1)->after('version');
            $table->boolean('overpayment_detected')->default(false)->index()->after('refunded_amount_agorot');
        });

        Schema::create('order_payments', function (Blueprint $table) {
            $table->id();
            $table->string('payment_reference', 40)->unique();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->unsignedBigInteger('amount_agorot');
            $table->string('currency', 3)->default('ILS');
            $table->string('method', 16)->index();
            $table->foreignId('transfer_account_id')->nullable()->constrained('transfer_accounts')->nullOnDelete();
            $table->json('transfer_account_snapshot')->nullable();
            $table->timestamp('paid_at')->index();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('external_reference', 120)->nullable()->index();
            $table->text('notes')->nullable();
            $table->boolean('excess_acknowledged')->default(false);
            $table->string('status', 16)->default('valid')->index();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->text('void_reason')->nullable();
            $table->string('idempotency_key', 100)->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();

            $table->unique(['order_id', 'idempotency_key'], 'order_payments_idempotency_unique');
        });

        Schema::create('refund_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->string('status', 24)->default('pending')->index();
            $table->unsignedTinyInteger('active_slot')
                ->virtualAs("CASE WHEN status IN ('pending', 'approved') THEN 1 ELSE NULL END");
            $table->text('reason');
            $table->unsignedBigInteger('requested_amount_agorot');
            $table->unsignedBigInteger('approved_amount_agorot')->nullable();
            $table->unsignedBigInteger('gross_received_snapshot_agorot');
            $table->unsignedBigInteger('net_received_snapshot_agorot');
            $table->unsignedInteger('order_financial_version');
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('requested_at');
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_notes')->nullable();
            $table->timestamps();

            $table->unique(['order_id', 'active_slot'], 'refund_reviews_active_unique');
        });

        Schema::create('order_refunds', function (Blueprint $table) {
            $table->id();
            $table->string('refund_reference', 40)->unique();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('refund_review_id')->constrained('refund_reviews')->restrictOnDelete();
            $table->string('classification', 16);
            $table->unsignedBigInteger('amount_agorot');
            $table->string('currency', 3)->default('ILS');
            $table->string('method', 16);
            $table->foreignId('transfer_account_id')->nullable()->constrained('transfer_accounts')->nullOnDelete();
            $table->json('transfer_account_snapshot')->nullable();
            $table->string('external_reference', 120)->nullable();
            $table->text('reason');
            $table->text('notes')->nullable();
            $table->timestamp('refunded_at')->index();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('idempotency_key', 100)->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();

            $table->unique('order_id', 'order_refunds_single_per_order_unique');
        });

        Schema::create('financial_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained('order_payments')->nullOnDelete();
            $table->foreignId('refund_review_id')->nullable()->constrained('refund_reviews')->nullOnDelete();
            $table->foreignId('refund_id')->nullable()->constrained('order_refunds')->nullOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 48)->index();
            $table->json('previous_values')->nullable();
            $table->json('new_values')->nullable();
            $table->text('reason')->nullable();
            $table->unsignedInteger('order_revision')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        throw new LogicException('Restore an approved backup to reverse the payments and refunds migration.');
    }
};
