<?php

namespace Tests\Feature;

use App\Jobs\ProcessMetaWebhookEvent;
use App\Services\InboxService;
use App\Support\CurrentBusiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\CreatesMerchant;
use Tests\TestCase;

class MetaWebhookAndInboxTest extends TestCase
{
    use CreatesMerchant, RefreshDatabase;

    public function test_meta_webhook_requires_signature_and_a_valid_verification_token(): void
    {
        config(['services.meta.webhook_verify_token' => 'verify-this', 'services.meta.app_secret' => 'app-secret']);
        $this->get('/api/webhooks/meta?hub.mode=subscribe&hub.verify_token=wrong&hub.challenge=abc')->assertForbidden();
        $this->get('/api/webhooks/meta?hub.mode=subscribe&hub.verify_token=verify-this&hub.challenge=abc')->assertOk()->assertSeeText('abc');
        $this->postJson('/api/webhooks/meta', ['object' => 'whatsapp_business_account'])->assertForbidden();
    }

    public function test_valid_meta_event_is_encrypted_mapped_and_queued_idempotently(): void
    {
        [, $business] = $this->createMerchant();
        DB::table('integration_connections')->insert([
            'business_id' => $business->id, 'provider' => 'whatsapp_cloud_api', 'category' => 'messaging',
            'status' => 'connected', 'provider_account_id' => 'phone-123', 'created_at' => now(), 'updated_at' => now(),
        ]);
        Queue::fake();
        config(['services.meta.app_secret' => 'app-secret']);
        $payload = ['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['field' => 'messages', 'value' => ['metadata' => ['phone_number_id' => 'phone-123'], 'messages' => []]]]]]];
        $raw = json_encode($payload, JSON_THROW_ON_ERROR);
        $request = fn () => $this->call('POST', '/api/webhooks/meta', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $raw, 'app-secret'),
        ], $raw);

        $request()->assertOk();
        $request()->assertOk();
        $this->assertDatabaseCount('provider_webhook_events', 1);
        $event = DB::table('provider_webhook_events')->first();
        $this->assertSame((int) $business->id, (int) $event->business_id);
        $this->assertSame('received', $event->status);
        $this->assertSame(json_encode($payload, JSON_THROW_ON_ERROR), Crypt::decryptString($event->encrypted_payload));
        Queue::assertPushed(ProcessMetaWebhookEvent::class, 1);
    }

    public function test_valid_but_unmapped_meta_event_is_retained_without_cross_tenant_guessing(): void
    {
        Queue::fake();
        config(['services.meta.app_secret' => 'app-secret']);
        $raw = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['value' => ['metadata' => ['phone_number_id' => 'unmapped']]]]]]], JSON_THROW_ON_ERROR);
        $this->call('POST', '/api/webhooks/meta', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $raw, 'app-secret')], $raw)->assertOk();
        $this->assertDatabaseHas('provider_webhook_events', ['provider_account_id' => 'unmapped', 'business_id' => null, 'status' => 'unmapped']);
        Queue::assertNothingPushed();
    }

    public function test_webhook_job_creates_encrypted_deduplicated_conversation_messages(): void
    {
        [, $business] = $this->createMerchant();
        DB::table('integration_connections')->insert([
            'business_id' => $business->id, 'provider' => 'whatsapp_cloud_api', 'category' => 'messaging',
            'status' => 'connected', 'provider_account_id' => 'phone-456', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $payload = ['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['field' => 'messages', 'value' => [
            'metadata' => ['phone_number_id' => 'phone-456'], 'contacts' => [['profile' => ['name' => 'Buyer'], 'wa_id' => '923001234567']],
            'messages' => [['id' => 'wamid-1', 'from' => '923001234567', 'timestamp' => (string) now()->timestamp, 'type' => 'text', 'text' => ['body' => 'Please order blue medium shirt']]],
        ]]]]]];
        $eventId = DB::table('provider_webhook_events')->insertGetId([
            'provider' => 'whatsapp_cloud_api', 'fingerprint' => hash('sha256', 'message-event'), 'provider_account_id' => 'phone-456',
            'business_id' => $business->id, 'encrypted_payload' => Crypt::encryptString(json_encode($payload, JSON_THROW_ON_ERROR)),
            'event_type' => 'messages', 'status' => 'received', 'received_at' => now(), 'expires_at' => now()->addDays(7), 'created_at' => now(), 'updated_at' => now(),
        ]);

        app(ProcessMetaWebhookEvent::class, ['eventId' => $eventId])->handle();
        app(ProcessMetaWebhookEvent::class, ['eventId' => $eventId])->handle();

        $this->assertDatabaseCount('conversations', 1);
        $this->assertDatabaseCount('conversation_messages', 1);
        $conversation = DB::table('conversations')->first();
        $message = DB::table('conversation_messages')->first();
        $this->assertSame(1, (int) $conversation->unread_count);
        $this->assertSame('Buyer', $conversation->profile_name);
        $this->assertSame('Please order blue medium shirt', Crypt::decryptString($message->encrypted_body));
        $this->assertSame('processed', DB::table('provider_webhook_events')->where('id', $eventId)->value('status'));
    }

    public function test_inbox_note_and_message_reads_are_business_scoped(): void
    {
        [$owner, $business] = $this->createMerchant();
        [, $otherBusiness] = $this->createMerchant(['name' => 'Other shop']);
        $connectionId = DB::table('integration_connections')->insertGetId(['business_id' => $business->id, 'provider' => 'whatsapp_cloud_api', 'category' => 'messaging', 'status' => 'connected', 'created_at' => now(), 'updated_at' => now()]);
        $conversationId = DB::table('conversations')->insertGetId(['business_id' => $business->id, 'integration_connection_id' => $connectionId, 'channel' => 'whatsapp', 'external_conversation_id' => '+923001234567', 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
        app(CurrentBusiness::class)->set($otherBusiness);
        try {
            app(InboxService::class)->addNote($conversationId, $owner->id, 'Should not be visible');
            $this->fail('Cross-business note write was not rejected.');
        } catch (HttpException) {
            $this->assertDatabaseCount('conversation_notes', 0);
        }
    }
}
