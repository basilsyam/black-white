<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offers', function (Blueprint $table) {
            if (! Schema::hasColumn('offers', 'retail_with_direct_discount')) {
                $table->boolean('retail_with_direct_discount')->default(true)->after('retail_value');
            }
            if (! Schema::hasColumn('offers', 'wholesale_with_direct_discount')) {
                $table->boolean('wholesale_with_direct_discount')->default(true)->after('wholesale_value');
            }
        });
    }

    public function down(): void
    {
        Schema::table('offers', function (Blueprint $table) {
            $cols = array_values(array_filter(
                ['retail_with_direct_discount', 'wholesale_with_direct_discount'],
                static fn (string $c): bool => Schema::hasColumn('offers', $c)
            ));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }
};
