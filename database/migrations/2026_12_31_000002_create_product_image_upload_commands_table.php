<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('product_image_upload_commands')) {
            return;
        }

        Schema::create('product_image_upload_commands', function (Blueprint $table) {
            $table->id();
            $table->string('command_key', 64)->unique();
            $table->string('payload_hash', 64);
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('image_ids');
            $table->timestamps();

            $table->index(['product_id', 'actor_id'], 'pi_upload_cmd_prod_actor_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_image_upload_commands');
    }
};
