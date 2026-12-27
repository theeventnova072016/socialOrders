<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table): void {
            $table->boolean('is_suspended')->default(false);
            $table->text('suspension_reason')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->foreignId('suspended_by')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::create('business_subscription_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('business_subscription_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event_type');
            $table->foreignId('previous_plan_id')->nullable()->constrained('subscription_plans')->nullOnDelete();
            $table->foreignId('requested_plan_id')->nullable()->constrained('subscription_plans')->nullOnDelete();
            $table->string('billing_period')->nullable();
            $table->string('status');
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('idempotency_key')->nullable();
            $table->json('safe_metadata')->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'idempotency_key']);
            $table->index(['business_id', 'created_at']);
        });

        Schema::create('platform_admin_activity_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action');
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->text('reason')->nullable();
            $table->json('safe_metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['created_at', 'action']);
        });

        Schema::create('platform_business_status_history', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->boolean('is_suspended');
            $table->text('reason');
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['business_id', 'created_at']);
        });

        Schema::create('platform_integrations', function (Blueprint $table): void {
            $table->id();
            $table->string('provider')->unique();
            $table->string('category');
            $table->string('display_name');
            $table->boolean('is_available')->default(false);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        DB::table('platform_integrations')->insert([
            ['provider' => 'whatsapp_cloud_api', 'category' => 'messaging', 'display_name' => 'WhatsApp Cloud API', 'is_available' => false, 'created_at' => now(), 'updated_at' => now()],
            ['provider' => 'instagram_messaging', 'category' => 'messaging', 'display_name' => 'Instagram Messaging', 'is_available' => false, 'created_at' => now(), 'updated_at' => now()],
            ['provider' => 'facebook_messenger', 'category' => 'messaging', 'display_name' => 'Facebook Messenger', 'is_available' => false, 'created_at' => now(), 'updated_at' => now()],
            ['provider' => 'courier', 'category' => 'courier', 'display_name' => 'Courier booking and tracking', 'is_available' => false, 'created_at' => now(), 'updated_at' => now()],
            ['provider' => 'ai_extraction', 'category' => 'ai', 'display_name' => 'AI message extraction', 'is_available' => false, 'created_at' => now(), 'updated_at' => now()],
            ['provider' => 'subscription_billing', 'category' => 'billing', 'display_name' => 'SocialOrder subscription billing', 'is_available' => false, 'created_at' => now(), 'updated_at' => now()],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_integrations');
        Schema::dropIfExists('platform_business_status_history');
        Schema::dropIfExists('platform_admin_activity_logs');
        Schema::dropIfExists('business_subscription_events');

        Schema::table('businesses', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('suspended_by');
            $table->dropColumn(['is_suspended', 'suspension_reason', 'suspended_at']);
        });
    }
};
