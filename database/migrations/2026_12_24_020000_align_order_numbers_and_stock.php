<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->unsignedInteger('next_order_number')->default(0);
        });

        Schema::dropIfExists('order_counters');

        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('stock_deducted_at')->nullable();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('inventory_applied');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->boolean('inventory_applied')->default(false);
            $table->dropColumn('stock_deducted_at');
        });

        Schema::table('businesses', function (Blueprint $table) {
            $table->dropColumn('next_order_number');
        });
    }
};
