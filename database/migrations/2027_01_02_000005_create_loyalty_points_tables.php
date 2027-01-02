<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('loyalty_settings')) {
            Schema::create('loyalty_settings', function (Blueprint $table): void {
                $table->id();
                $table->boolean('enabled')->default(false);
                $table->timestamp('activated_at')->nullable();
                $table->boolean('show_retail')->default(true);
                $table->boolean('show_wholesale')->default(false);
                $table->unsignedInteger('points_per_ils')->default(1);
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('loyalty_accounts')) {
            Schema::create('loyalty_accounts', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
                $table->string('audience', 20)->default('retail')->index();
                $table->unsignedBigInteger('balance_points')->default(0);
                $table->unsignedBigInteger('total_earned_points')->default(0);
                $table->unsignedBigInteger('total_used_points')->default(0);
                $table->unsignedBigInteger('total_reversed_points')->default(0);
                $table->unsignedBigInteger('pending_settlement_points')->default(0);
                $table->unsignedInteger('version')->default(1);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('loyalty_point_movements')) {
            Schema::create('loyalty_point_movements', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('loyalty_account_id')->constrained('loyalty_accounts')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
                $table->string('movement_type', 40);
                $table->bigInteger('points_delta');
                $table->unsignedBigInteger('balance_before');
                $table->unsignedBigInteger('balance_after');
                $table->bigInteger('settlement_delta')->default(0);
                $table->unsignedBigInteger('eligible_amount_agorot')->nullable();
                $table->string('reason', 500)->nullable();
                $table->string('reference', 120)->nullable();
                $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('actor_type', 30)->default('system');
                $table->string('idempotency_key', 160)->nullable()->unique();
                $table->json('metadata')->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->index(['user_id', 'created_at']);
                $table->index(['order_id', 'movement_type']);
                $table->index(['movement_type', 'created_at']);
            });
        }

        if (! Schema::hasTable('loyalty_period_logs')) {
            Schema::create('loyalty_period_logs', function (Blueprint $table): void {
                $table->id();
                $table->string('action', 40);
                $table->boolean('enabled')->default(false);
                $table->boolean('show_retail')->default(true);
                $table->boolean('show_wholesale')->default(false);
                $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('notes', 500)->nullable();
                $table->timestamp('created_at')->useCurrent();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_period_logs');
        Schema::dropIfExists('loyalty_point_movements');
        Schema::dropIfExists('loyalty_accounts');
        Schema::dropIfExists('loyalty_settings');
    }
};
