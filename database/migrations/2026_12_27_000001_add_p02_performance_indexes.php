<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->index('submitted_at', 'orders_submitted_at_idx');
            $table->index('confirmed_at', 'orders_confirmed_at_idx');
            $table->index('delivered_at', 'orders_delivered_at_idx');
        });

        Schema::table('product_variants', function (Blueprint $table) {
            $table->index(['product_id', 'is_active', 'deleted_at', 'stock_quantity'], 'pv_prod_active_del_stock_idx');
        });

        Schema::table('order_histories', function (Blueprint $table) {
            $table->index(['actor_id', 'created_at', 'action'], 'order_hist_actor_time_action_idx');
        });

        Schema::table('order_payments', function (Blueprint $table) {
            $table->index(['recorded_by', 'created_at'], 'order_pay_recorder_time_idx');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex('orders_submitted_at_idx');
            $table->dropIndex('orders_confirmed_at_idx');
            $table->dropIndex('orders_delivered_at_idx');
        });

        Schema::table('product_variants', function (Blueprint $table) {
            $table->dropIndex('pv_prod_active_del_stock_idx');
        });

        Schema::table('order_histories', function (Blueprint $table) {
            $table->dropIndex('order_hist_actor_time_action_idx');
        });

        Schema::table('order_payments', function (Blueprint $table) {
            $table->dropIndex('order_pay_recorder_time_idx');
        });
    }
};
