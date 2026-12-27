<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->text('address')->nullable();
            $table->string('contact')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['business_id', 'name']);
        });

        Schema::create('warehouse_stocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('warehouse_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('on_hand')->default(0);
            $table->unsignedInteger('reserved')->default(0);
            $table->unsignedInteger('quarantined')->default(0);
            $table->timestamps();
            $table->unique(['warehouse_id', 'product_variant_id']);
            $table->index(['business_id', 'product_variant_id']);
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('warehouse_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->integer('quantity');
            $table->string('reason');
            $table->string('reference')->nullable();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'created_at']);
        });

        Schema::create('integration_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('provider');
            $table->string('category');
            $table->string('status')->default('not_configured');
            $table->json('safe_metadata')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'provider', 'category']);
        });

        Schema::create('subscription_plans', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('description')->nullable();
            $table->decimal('monthly_price', 12, 2)->default(0);
            $table->decimal('yearly_price', 12, 2)->default(0);
            $table->json('entitlements')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('business_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('subscription_plan_id')->constrained()->restrictOnDelete();
            $table->string('status')->default('pending_provider');
            $table->string('billing_period')->default('monthly');
            $table->string('provider')->nullable();
            $table->string('provider_reference')->nullable();
            $table->timestamp('current_period_ends_at')->nullable();
            $table->timestamps();
        });

        // Preserve legacy variant quantities by assigning each existing business a default warehouse.
        foreach (DB::table('businesses')->select('id', 'name')->get() as $business) {
            $warehouseId = DB::table('warehouses')->insertGetId([
                'business_id' => $business->id, 'name' => 'Main warehouse', 'is_active' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach (DB::table('product_variants')->where('business_id', $business->id)->get(['id', 'stock_quantity']) as $variant) {
                DB::table('warehouse_stocks')->insert([
                    'business_id' => $business->id, 'warehouse_id' => $warehouseId,
                    'product_variant_id' => $variant->id, 'on_hand' => $variant->stock_quantity,
                    'reserved' => 0, 'quarantined' => 0, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }

        Schema::create('platform_admins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_admins');
        Schema::dropIfExists('business_subscriptions');
        Schema::dropIfExists('subscription_plans');
        Schema::dropIfExists('integration_connections');
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('warehouse_stocks');
        Schema::dropIfExists('warehouses');
    }
};
