<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('homepage_sections', function (Blueprint $table) {
            foreach (['ar', 'en', 'he'] as $locale) {
                if (! Schema::hasColumn('homepage_sections', "banner_tagline_{$locale}")) {
                    $table->string("banner_tagline_{$locale}", 255)->nullable()->after("name_{$locale}");
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('homepage_sections', function (Blueprint $table) {
            $cols = array_values(array_filter(
                ['banner_tagline_ar', 'banner_tagline_en', 'banner_tagline_he'],
                static fn (string $col): bool => Schema::hasColumn('homepage_sections', $col)
            ));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }
};
