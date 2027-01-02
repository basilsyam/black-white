<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            // Nullable preserves the identity and visibility of all existing products.
            $table->string('group_code', 80)->nullable()->unique();
            $table->string('audience', 16)->nullable()->index();
        });

        Schema::table('product_variants', function (Blueprint $table) {
            $table->string('barcode', 100)->nullable()->unique();
            $table->unsignedSmallInteger('retail_discount_bps')->default(0);
            $table->unsignedSmallInteger('wholesale_discount_bps')->default(0);
            $table->unsignedBigInteger('retail_price_agorot')->nullable()->change();
        });
    }

    public function down(): void
    {
        // A no-op down() would remove the migration record while leaving its
        // columns behind, causing the next migrate to fail on duplicate columns.
        throw new RuntimeException('CU03 commerce columns require a reviewed data-preserving rollback.');
    }
};
