<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('policy_accepted_at')->nullable();
            $table->string('terms_version', 60)->nullable();
            $table->string('returns_version', 60)->nullable();
            $table->string('privacy_version', 60)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn(['policy_accepted_at', 'terms_version', 'returns_version', 'privacy_version']));
    }
};
