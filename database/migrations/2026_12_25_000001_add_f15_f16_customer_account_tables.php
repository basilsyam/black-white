<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('phone_canonical', 20)->nullable()->unique()->after('phone');
            $table->timestamp('phone_verified_at')->nullable()->after('email_verified_at');
            $table->timestamp('terms_accepted_at')->nullable()->after('decision_at');
            $table->string('terms_version', 40)->nullable()->after('terms_accepted_at');
            $table->string('privacy_version', 40)->nullable()->after('terms_version');
            $table->string('suspended_reason', 255)->nullable()->after('active');
            $table->timestamp('suspended_at')->nullable()->after('suspended_reason');
            $table->foreignId('suspended_by')->nullable()->after('suspended_at')->constrained('users')->nullOnDelete();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('customer_user_id')
                ->nullable()
                ->after('wholesale_account_id')
                ->constrained('users')
                ->nullOnDelete();
            $table->index(['customer_user_id', 'submitted_at'], 'orders_customer_submitted_idx');
            $table->index(['customer_user_id', 'status'], 'orders_customer_status_idx');
        });

        Schema::create('customer_addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('label', 80)->nullable();
            $table->string('recipient_name', 120);
            $table->string('phone', 20);
            $table->string('delivery_region_id', 60);
            $table->string('governorate', 120);
            $table->string('street', 255);
            $table->string('building_identifier', 120);
            $table->string('additional_address', 255)->nullable();
            $table->string('delivery_instructions', 500)->nullable();
            $table->boolean('is_default')->default(false);
            $table->unsignedTinyInteger('default_slot')->nullable()
                ->virtualAs('CASE WHEN is_default = 1 THEN 1 ELSE NULL END');
            $table->timestamps();

            $table->unique(['user_id', 'default_slot'], 'customer_addresses_user_default_unique');
            $table->index(['user_id', 'updated_at'], 'customer_addresses_user_updated_idx');
        });

        Schema::create('customer_wishlist_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['user_id', 'product_id'], 'customer_wishlist_user_product_unique');
            $table->index(['user_id', 'created_at'], 'customer_wishlist_user_created_idx');
        });

        Schema::create('customer_cart_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained('product_variants')->cascadeOnDelete();
            $table->unsignedInteger('quantity');
            $table->timestamps();

            $table->unique(['user_id', 'product_variant_id'], 'customer_cart_user_variant_unique');
        });

        Schema::create('customer_password_recovery_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->string('purpose', 32)->default('customer_recovery');
            $table->foreignId('issued_by')->constrained('users')->restrictOnDelete();
            $table->string('verification_method', 40);
            $table->string('verification_outcome', 24);
            $table->string('reason', 255);
            $table->timestamp('expires_at')->index();
            $table->timestamp('used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'used_at', 'revoked_at'], 'customer_recovery_active_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_password_recovery_tokens');
        Schema::dropIfExists('customer_cart_items');
        Schema::dropIfExists('customer_wishlist_items');
        Schema::dropIfExists('customer_addresses');

        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex('orders_customer_submitted_idx');
            $table->dropIndex('orders_customer_status_idx');
            $table->dropConstrainedForeignId('customer_user_id');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('suspended_by');
            $table->dropUnique(['phone_canonical']);
            $table->dropColumn([
                'phone_canonical',
                'phone_verified_at',
                'terms_accepted_at',
                'terms_version',
                'privacy_version',
                'suspended_reason',
                'suspended_at',
            ]);
        });
    }
};
