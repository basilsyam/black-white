<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('perfume_gender', 16)->nullable()->index();
            $table->index(['product_type', 'perfume_gender', 'publication_status', 'id'], 'products_type_gender_pub_idx');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex('products_type_gender_pub_idx');
            $table->dropIndex(['perfume_gender']);
            $table->dropColumn('perfume_gender');
        });
    }
};
