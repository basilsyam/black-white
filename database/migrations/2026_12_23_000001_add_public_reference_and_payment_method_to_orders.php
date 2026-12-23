<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('public_reference', 24)->nullable()->unique();
            $table->string('payment_method', 40)->nullable();
        });

        DB::table('orders')->select('id')->orderBy('id')->chunkById(200, function ($orders) {
            foreach ($orders as $order) {
                do {
                    $reference = 'BW-'.Str::upper(Str::random(16));
                } while (DB::table('orders')->where('public_reference', $reference)->exists());
                DB::table('orders')->where('id', $order->id)->whereNull('public_reference')->update(['public_reference' => $reference]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn(['public_reference', 'payment_method']));
    }
};
