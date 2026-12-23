<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            foreach (['ar', 'en', 'he'] as $locale) {
                $table->text('additional_info_'.$locale)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn(['additional_info_ar', 'additional_info_en', 'additional_info_he']));
    }
};
