<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('integration_connections', function (Blueprint $table): void {
            $table->string('provider_account_id')->nullable();
            $table->longText('encrypted_credentials')->nullable();
            $table->json('granted_scopes')->nullable();
            $table->timestamp('token_expires_at')->nullable();
            $table->string('last_error_code')->nullable();
            $table->index(['provider', 'provider_account_id']);
        });

        Schema::create('provider_webhook_events', function (Blueprint $table): void {
            $table->id();
            $table->string('provider');
            $table->string('fingerprint', 64);
            $table->string('provider_account_id')->nullable();
            $table->foreignId('business_id')->nullable()->constrained()->nullOnDelete();
            $table->longText('encrypted_payload');
            $table->string('event_type')->nullable();
            $table->string('status')->default('received');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->string('error_code')->nullable();
            $table->timestamp('received_at')->useCurrent();
            $table->timestamp('processed_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->unique(['provider', 'fingerprint']);
            $table->index(['business_id', 'status', 'received_at']);
        });

        Schema::create('conversations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('integration_connection_id')->constrained()->cascadeOnDelete();
            $table->string('channel');
            $table->string('external_conversation_id');
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('assigned_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('profile_name')->nullable();
            $table->string('status')->default('open');
            $table->unsignedInteger('unread_count')->default(0);
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();
            $table->unique(['integration_connection_id', 'external_conversation_id'], 'conversations_connection_external_unique');
            $table->index(['business_id', 'status', 'last_message_at']);
            $table->index(['business_id', 'assigned_user_id', 'status']);
        });

        Schema::create('conversation_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->string('external_message_id')->nullable();
            $table->string('direction');
            $table->string('message_type')->default('text');
            $table->longText('encrypted_body')->nullable();
            $table->string('provider_media_id')->nullable();
            $table->string('provider_status')->nullable();
            $table->timestamp('occurred_at')->nullable();
            $table->timestamps();
            $table->unique(['conversation_id', 'external_message_id']);
            $table->index(['business_id', 'conversation_id', 'occurred_at'], 'conversation_messages_timeline_index');
        });

        Schema::create('conversation_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->longText('encrypted_body');
            $table->timestamp('created_at')->useCurrent();
            $table->index(['business_id', 'conversation_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conversation_notes');
        Schema::dropIfExists('conversation_messages');
        Schema::dropIfExists('conversations');
        Schema::dropIfExists('provider_webhook_events');
        Schema::table('integration_connections', function (Blueprint $table): void {
            $table->dropIndex(['provider', 'provider_account_id']);
            $table->dropColumn(['provider_account_id', 'encrypted_credentials', 'granted_scopes', 'token_expires_at', 'last_error_code']);
        });
    }
};
