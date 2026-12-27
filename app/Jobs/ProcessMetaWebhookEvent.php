<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Throwable;

class ProcessMetaWebhookEvent implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /**
     * Create a new job instance.
     */
    public function __construct(public int $eventId)
    {
        //
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $claimed = DB::table('provider_webhook_events')->where('id', $this->eventId)->where('status', 'received')->update(['status' => 'processing', 'updated_at' => now()]);
        if (! $claimed) {
            return;
        }
        $event = DB::table('provider_webhook_events')->where('id', $this->eventId)->where('status', 'processing')->first();
        if (! $event || ! $event->business_id) {
            return;
        }
        DB::table('provider_webhook_events')->where('id', $event->id)->increment('attempts');
        try {
            $payload = json_decode(Crypt::decryptString($event->encrypted_payload), true, 512, JSON_THROW_ON_ERROR);
            foreach (($payload['entry'] ?? []) as $entry) {
                foreach (($entry['changes'] ?? []) as $change) {
                    $value = $change['value'] ?? [];
                    $phoneId = (string) data_get($value, 'metadata.phone_number_id', '');
                    $connection = DB::table('integration_connections')->where('business_id', $event->business_id)
                        ->where('provider', 'whatsapp_cloud_api')->where('provider_account_id', $phoneId)->where('status', 'connected')->first();
                    if (! $connection) {
                        continue;
                    }
                    foreach (($value['messages'] ?? []) as $message) {
                        $externalId = (string) ($message['id'] ?? '');
                        $from = (string) ($message['from'] ?? '');
                        if ($externalId === '' || $from === '') {
                            continue;
                        }
                        $conversation = DB::table('conversations')->where('integration_connection_id', $connection->id)
                            ->where('external_conversation_id', $from)->first();
                        $customer = DB::table('customers')->where('business_id', $event->business_id)->where('phone', $from)->first();
                        if (! $conversation) {
                            $conversationId = DB::table('conversations')->insertGetId([
                                'business_id' => $event->business_id, 'integration_connection_id' => $connection->id,
                                'channel' => 'whatsapp', 'external_conversation_id' => $from,
                                'customer_id' => $customer?->id, 'profile_name' => data_get($value, 'contacts.0.profile.name'),
                                'status' => 'open', 'unread_count' => 0, 'last_message_at' => now(), 'created_at' => now(), 'updated_at' => now(),
                            ]);
                        } else {
                            $conversationId = (int) $conversation->id;
                            if (! $conversation->customer_id && $customer) {
                                DB::table('conversations')->where('id', $conversationId)->update(['customer_id' => $customer->id, 'updated_at' => now()]);
                            }
                        }
                        $kind = (string) ($message['type'] ?? 'unknown');
                        $body = $kind === 'text' ? data_get($message, 'text.body') : null;
                        $mediaId = $kind !== 'text' ? data_get($message, $kind.'.id') : null;
                        $inserted = DB::table('conversation_messages')->insertOrIgnore([
                            'business_id' => $event->business_id, 'conversation_id' => $conversationId,
                            'external_message_id' => $externalId, 'direction' => 'inbound', 'message_type' => $kind,
                            'encrypted_body' => $body === null ? null : Crypt::encryptString((string) $body),
                            'provider_media_id' => $mediaId, 'occurred_at' => isset($message['timestamp']) ? now()->setTimestamp((int) $message['timestamp']) : now(),
                            'created_at' => now(), 'updated_at' => now(),
                        ]);
                        if ($inserted) {
                            DB::table('conversations')->where('id', $conversationId)->increment('unread_count');
                        }
                        $latestAt = DB::table('conversation_messages')->where('conversation_id', $conversationId)->max('occurred_at');
                        DB::table('conversations')->where('id', $conversationId)->update(['last_message_at' => $latestAt, 'updated_at' => now()]);
                    }
                }
            }
            DB::table('provider_webhook_events')->where('id', $event->id)->update([
                'status' => 'processed', 'processed_at' => now(), 'encrypted_payload' => '', 'updated_at' => now(),
            ]);
        } catch (Throwable $exception) {
            DB::table('provider_webhook_events')->where('id', $event->id)->update([
                'status' => $this->attempts() >= $this->tries ? 'failed' : 'received',
                'error_code' => 'processing_failed', 'updated_at' => now(),
            ]);
            throw $exception;
        }
    }
}
