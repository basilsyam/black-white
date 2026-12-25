<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique('order_invoices_order_unique')->constrained('orders')->cascadeOnDelete();
            $table->string('invoice_number', 40)->unique('order_invoices_number_unique');
            $table->string('language', 5)->default('ar');
            $table->string('currency', 3)->default('ILS');
            $table->json('snapshot');
            $table->timestamp('issued_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_invoices');
    }
};
