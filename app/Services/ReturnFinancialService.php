<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Support\CurrentBusiness;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

class ReturnFinancialService
{
    public function record(int $returnId, string $type, string $amount, array $data, int $actorId): int
    {
        if (! in_array($type, ['refund', 'additional_payment'], true)) {
            throw new DomainException('Choose refund or additional payment.');
        }
        $money = Money::of($amount);
        if (Money::compare($money, '0.00') <= 0) {
            throw new DomainException('Amount must be greater than zero.');
        }
        $businessId = app(CurrentBusiness::class)->require()->id;

        return DB::transaction(function () use ($returnId, $type, $money, $data, $actorId, $businessId) {
            $request = DB::table('return_requests')->where('id', $returnId)->where('business_id', $businessId)->lockForUpdate()->first();
            if (! $request || ! in_array($request->status, ['approved', 'received', 'completed'], true)) {
                throw new DomainException('Financial entries require an approved return or exchange.');
            }

            return DB::table('return_financial_entries')->insertGetId([
                'business_id' => $businessId, 'return_request_id' => $returnId, 'type' => $type, 'amount' => $money,
                'status' => 'pending', 'reference' => $data['reference'] ?? null, 'payment_date' => $data['payment_date'] ?? null,
                'notes' => $data['notes'] ?? null, 'recorded_by' => $actorId, 'created_at' => now(), 'updated_at' => now(),
            ]);
        });
    }

    public function markPaid(int $entryId, int $actorId): void
    {
        $businessId = app(CurrentBusiness::class)->require()->id;
        DB::transaction(function () use ($entryId, $actorId, $businessId) {
            $entry = DB::table('return_financial_entries')->where('id', $entryId)->where('business_id', $businessId)->lockForUpdate()->first();
            if (! $entry || $entry->status !== 'pending') {
                throw new DomainException('This return financial entry is already settled or unavailable.');
            }
            DB::table('return_financial_entries')->where('id', $entryId)->update(['status' => 'paid', 'settled_by' => $actorId, 'settled_at' => now(), 'updated_at' => now()]);
            DB::table('business_activity_logs')->insert(['business_id' => $businessId, 'user_id' => $actorId, 'action' => 'return.financial_settled', 'subject_type' => 'return_financial_entry', 'subject_id' => $entryId, 'created_at' => now()]);
        });
    }
}
