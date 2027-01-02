<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('store_settings') && ! Schema::hasColumn('store_settings', 'search_suggestions_limit')) {
            Schema::table('store_settings', function (Blueprint $table): void {
                $table->unsignedInteger('search_suggestions_limit')->default(12)->after('retail_perfume_limit');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('store_settings') && Schema::hasColumn('store_settings', 'search_suggestions_limit')) {
            Schema::table('store_settings', function (Blueprint $table): void {
                $table->dropColumn('search_suggestions_limit');
            });
        }
    }
};
