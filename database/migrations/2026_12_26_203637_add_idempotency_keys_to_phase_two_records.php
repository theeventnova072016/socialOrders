<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cod_settlements', function (Blueprint $table) {
            $table->string('idempotency_key', 64)->nullable();
            $table->unique(['business_id', 'idempotency_key'], 'cod_settlement_idempotency_unique');
        });
        Schema::table('return_requests', function (Blueprint $table) {
            $table->string('idempotency_key', 64)->nullable();
            $table->unique(['business_id', 'idempotency_key'], 'return_request_idempotency_unique');
        });
    }

    public function down(): void
    {
        Schema::table('return_requests', function (Blueprint $table) {
            $table->dropUnique('return_request_idempotency_unique');
            $table->dropColumn('idempotency_key');
        });
        Schema::table('cod_settlements', function (Blueprint $table) {
            $table->dropUnique('cod_settlement_idempotency_unique');
            $table->dropColumn('idempotency_key');
        });
    }
};
