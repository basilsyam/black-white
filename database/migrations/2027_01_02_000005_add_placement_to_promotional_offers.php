<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('promotional_offers', function (Blueprint $table) {
            $table->string('placement', 30)->default('home_and_offers');
        });
    }

    public function down(): void
    {
        Schema::table('promotional_offers', function (Blueprint $table) {
            $table->dropColumn('placement');
        });
    }
};
