<?php

namespace App\Services;

use App\Support\CurrentBusiness;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InboxService
{
    public function conversations(string $search = '', string $status = 'open'): Collection
    {
        $businessId = app(CurrentBusiness::class)->require()->id;

        return DB::table('conversations as c')->leftJoin('customers as cu', 'cu.id', '=', 'c.customer_id')
            ->where('c.business_id', $businessId)->when($status !== 'all', fn ($q) => $q->where('c.status', $status))
            ->when(trim($search) !== '', fn ($q) => $q->where(fn ($s) => $s->where('c.external_conversation_id', 'like', '%'.trim($search).'%')->orWhere('c.profile_name', 'like', '%'.trim($search).'%')->orWhere('cu.name', 'like', '%'.trim($search).'%')))
            ->select('c.*', 'cu.name as customer_name')->orderByDesc('c.last_message_at')->limit(100)->get();
    }

    public function messages(int $conversationId): Collection
    {
        $businessId = app(CurrentBusiness::class)->require()->id;
        $conversation = DB::table('conversations')->where('business_id', $businessId)->where('id', $conversationId)->first();
        abort_unless($conversation, 404);
        DB::table('conversations')->where('id', $conversationId)->update(['unread_count' => 0]);

        return DB::table('conversation_messages')->where('business_id', $businessId)->where('conversation_id', $conversationId)->orderBy('occurred_at')->orderBy('id')->get()->map(function ($message) {
            $message->body = $message->encrypted_body ? Crypt::decryptString($message->encrypted_body) : null;

            return $message;
        });
    }

    public function notes(int $conversationId): Collection
    {
        $businessId = app(CurrentBusiness::class)->require()->id;

        return DB::table('conversation_notes as n')->leftJoin('users as u', 'u.id', '=', 'n.user_id')->where('n.business_id', $businessId)->where('n.conversation_id', $conversationId)
            ->select('n.*', 'u.name as author')->orderBy('n.id')->get()->map(function ($note) {
                $note->body = Crypt::decryptString($note->encrypted_body);

                return $note;
            });
    }

    public function addNote(int $conversationId, int $userId, string $body): void
    {
        $businessId = app(CurrentBusiness::class)->require()->id;
        abort_unless(DB::table('conversations')->where('business_id', $businessId)->where('id', $conversationId)->exists(), 404);
        if (trim($body) === '') {
            throw ValidationException::withMessages(['note' => 'Enter an internal note.']);
        }
        DB::table('conversation_notes')->insert(['business_id' => $businessId, 'conversation_id' => $conversationId, 'user_id' => $userId, 'encrypted_body' => Crypt::encryptString(trim($body)), 'created_at' => now()]);
    }

    public function setStatus(int $conversationId, string $status): void
    {
        abort_unless(in_array($status, ['open', 'pending', 'closed'], true), 422);
        $businessId = app(CurrentBusiness::class)->require()->id;
        abort_unless(DB::table('conversations')->where('business_id', $businessId)->where('id', $conversationId)->exists(), 404);
        DB::table('conversations')->where('business_id', $businessId)->where('id', $conversationId)->update(['status' => $status, 'updated_at' => now()]);
    }

    public function draftText(int $conversationId): string
    {
        $businessId = app(CurrentBusiness::class)->require()->id;
        abort_unless(DB::table('conversations')->where('business_id', $businessId)->where('id', $conversationId)->exists(), 404);
        $message = DB::table('conversation_messages')->where('business_id', $businessId)->where('conversation_id', $conversationId)->where('direction', 'inbound')->whereNotNull('encrypted_body')->orderByDesc('occurred_at')->first();

        return $message && $message->encrypted_body ? Crypt::decryptString($message->encrypted_body) : '';
    }
}
