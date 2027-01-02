<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('promotional_offers')) {
            Schema::table('promotional_offers', function (Blueprint $table): void {
                if (! Schema::hasColumn('promotional_offers', 'targeting_mode')) {
                    $table->string('targeting_mode', 24)->default('audience')->after('audience')->index();
                }
                if (! Schema::hasColumn('promotional_offers', 'allow_with_other_offers')) {
                    $table->boolean('allow_with_other_offers')->default(false)->after('allow_with_coupons');
                }
                if (! Schema::hasColumn('promotional_offers', 'allow_limit_exception')) {
                    $table->boolean('allow_limit_exception')->default(false)->after('allow_with_other_offers');
                }
                if (! Schema::hasColumn('promotional_offers', 'exception_max_quantity')) {
                    $table->unsignedInteger('exception_max_quantity')->nullable()->after('allow_limit_exception');
                }
            });
        }

        if (! Schema::hasTable('promotional_offer_merchants')) {
            Schema::create('promotional_offer_merchants', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('promotional_offer_id')->constrained('promotional_offers')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->timestamp('created_at')->nullable();

                $table->unique(['promotional_offer_id', 'user_id'], 'promo_offer_merchants_unique');
                $table->index(['user_id', 'promotional_offer_id'], 'promo_offer_merchants_user_idx');
            });
        }

        if (! Schema::hasTable('store_settings')) {
            Schema::create('store_settings', function (Blueprint $table): void {
                $table->id();
                $table->unsignedInteger('retail_perfume_limit')->default(2);
                $table->unsignedInteger('version')->default(1);
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('store_settings');
        Schema::dropIfExists('promotional_offer_merchants');

        if (Schema::hasTable('promotional_offers')) {
            Schema::table('promotional_offers', function (Blueprint $table): void {
                foreach (['exception_max_quantity', 'allow_limit_exception', 'allow_with_other_offers', 'targeting_mode'] as $col) {
                    if (Schema::hasColumn('promotional_offers', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
