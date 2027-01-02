<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('home_price_filters', function (Blueprint $table) {
            $table->unsignedBigInteger('minimum_agorot')->default(0);
            $table->dropUnique('home_price_market_threshold_unique');
        });
        Schema::table('home_price_filters', function (Blueprint $table) {
            $table->unique(['market', 'minimum_agorot', 'threshold_agorot'], 'home_price_range_unique');
        });
    }

    public function down(): void
    {
        // Multiple ranges may share an upper bound. Refuse a lossy rollback.
        $duplicate = DB::table('home_price_filters')
            ->select('market', 'threshold_agorot')->groupBy('market', 'threshold_agorot')
            ->havingRaw('COUNT(*) > 1')->exists();
        if ($duplicate) {
            throw new RuntimeException('Resolve duplicate upper bounds before rolling back price ranges.');
        }
        Schema::table('home_price_filters', function (Blueprint $table) {
            $table->dropUnique('home_price_range_unique');
            $table->unique(['market', 'threshold_agorot'], 'home_price_market_threshold_unique');
            $table->dropColumn('minimum_agorot');
        });
    }
};
