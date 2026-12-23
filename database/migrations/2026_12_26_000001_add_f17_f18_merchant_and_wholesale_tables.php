<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_variants', function (Blueprint $table) {
            $table->unsignedBigInteger('wholesale_price_agorot')->nullable()->change();
        });

        Schema::create('merchant_applications', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 24)->unique();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('business_name', 140);
            $table->string('responsible_name', 120);
            $table->string('business_phone', 20);
            $table->string('business_email', 254);
            $table->string('country', 80);
            $table->string('city', 120);
            $table->string('business_address', 300);
            $table->string('status', 20)->default('pending');
            $table->unsignedTinyInteger('active_pending_slot')->nullable()
                ->virtualAs("CASE WHEN status = 'pending' THEN 1 ELSE NULL END");
            $table->string('rejection_reason', 300)->nullable();
            $table->string('suspension_reason', 300)->nullable();
            $table->foreignId('decision_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decision_at')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();

            $table->unique(['user_id', 'active_pending_slot'], 'merchant_apps_user_pending_unique');
            $table->index(['user_id', 'status'], 'merchant_apps_user_status_idx');
            $table->index(['status', 'created_at'], 'merchant_apps_status_created_idx');
        });

        Schema::create('merchant_profile_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('application_id')->constrained('merchant_applications')->cascadeOnDelete();
            $table->string('business_name', 140);
            $table->string('responsible_name', 120);
            $table->string('business_phone', 20);
            $table->string('business_email', 254);
            $table->string('country', 80);
            $table->string('city', 120);
            $table->string('business_address', 300);
            $table->string('status', 20)->default('pending');
            $table->unsignedTinyInteger('pending_slot')->nullable()
                ->virtualAs("CASE WHEN status = 'pending' THEN 1 ELSE NULL END");
            $table->string('review_reason', 300)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'pending_slot'], 'merchant_profile_changes_pending_unique');
            $table->index(['status', 'created_at'], 'merchant_profile_changes_status_idx');
        });

        Schema::create('wholesale_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('is_enabled')->default(false);
            $table->unsignedBigInteger('min_order_agorot')->default(0);
            $table->string('currency', 3)->default('ILS');
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        DB::table('wholesale_settings')->insert([
            'is_enabled' => false,
            'min_order_agorot' => 0,
            'currency' => 'ILS',
            'version' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('wholesale_settings');
        Schema::dropIfExists('merchant_profile_changes');
        Schema::dropIfExists('merchant_applications');
    }
};
