<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('create_command_key', 64)->nullable()->unique();
            $table->string('create_command_hash', 64)->nullable();
        });
    }

    public function down(): void
    {
        throw new LogicException('Preserve product creation receipts; restore an approved backup to reverse this migration.');
    }
};
