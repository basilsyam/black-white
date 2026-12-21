<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offers', function (Blueprint $table) {
            $table->string('placement', 24)->default('offers_only');
            $table->string('creation_key', 64)->nullable()->unique();
            $table->string('creation_hash', 64)->nullable();
        });
    }

    public function down(): void
    {
        throw new LogicException('Preserve offer history: restore an approved backup to reverse this migration.');
    }
};
