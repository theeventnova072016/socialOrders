<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessMetaWebhookEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class MetaWebhookController extends Controller
{
    public function __invoke(Request $request): Response|JsonResponse
    {
        if ($request->isMethod('get')) {
            $token = (string) config('services.meta.webhook_verify_token');
            abort_if($token === '', 503, 'Meta webhook verification is not configured.');
            $mode = $request->query('hub.mode', $request->query('hub_mode'));
            $verifyToken = $request->query('hub.verify_token', $request->query('hub_verify_token'));
            $challenge = $request->query('hub.challenge', $request->query('hub_challenge'));
            abort_unless($mode === 'subscribe' && hash_equals($token, (string) $verifyToken), 403);

            return response((string) $challenge, 200)->header('Content-Type', 'text/plain');
        }

        $secret = (string) config('services.meta.app_secret');
        abort_if($secret === '', 503, 'Meta webhook signing is not configured.');
        $signature = (string) $request->header('X-Hub-Signature-256');
        $expected = 'sha256='.hash_hmac('sha256', $request->getContent(), $secret);
        abort_unless($signature !== '' && hash_equals($expected, $signature), 403, 'Invalid webhook signature.');

        $payload = $request->json()->all();
        abort_unless(($payload['object'] ?? null) === 'whatsapp_business_account', 422, 'Unsupported Meta webhook object.');
        $fingerprint = hash('sha256', $request->getContent());
        $first = false;
        $eventId = DB::transaction(function () use ($payload, $fingerprint, &$first): int {
            $existing = DB::table('provider_webhook_events')->where('provider', 'whatsapp_cloud_api')->where('fingerprint', $fingerprint)->first();
            if ($existing) {
                return (int) $existing->id;
            }
            $phoneId = data_get($payload, 'entry.0.changes.0.value.metadata.phone_number_id');
            $connection = $phoneId ? DB::table('integration_connections')
                ->where('provider', 'whatsapp_cloud_api')->where('provider_account_id', (string) $phoneId)
                ->where('status', 'connected')->first() : null;
            $first = true;

            $inserted = DB::table('provider_webhook_events')->insertOrIgnore([
                'provider' => 'whatsapp_cloud_api', 'fingerprint' => $fingerprint,
                'provider_account_id' => $phoneId ? (string) $phoneId : null,
                'business_id' => $connection?->business_id,
                'encrypted_payload' => Crypt::encryptString(json_encode($payload, JSON_THROW_ON_ERROR)),
                'event_type' => (string) data_get($payload, 'entry.0.changes.0.field', 'unknown'),
                'status' => $connection ? 'received' : 'unmapped',
                'expires_at' => now()->addDays(7), 'received_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $first = $inserted === 1;

            return (int) DB::table('provider_webhook_events')->where('provider', 'whatsapp_cloud_api')->where('fingerprint', $fingerprint)->value('id');
        });
        if ($first && DB::table('provider_webhook_events')->where('id', $eventId)->value('status') === 'received') {
            ProcessMetaWebhookEvent::dispatch($eventId);
        }

        return response()->json(['received' => true], 200);
    }
}
