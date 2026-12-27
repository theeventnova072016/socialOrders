<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Support\CurrentBusiness;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

class CodSettlementService
{
    public function record(int $shipmentId, array $data, int $actorId): int
    {
        $businessId = app(CurrentBusiness::class)->require()->id;
        $key = (string) ($data['idempotency_key'] ?? '');
        if ($key === '') {
            throw new DomainException('An idempotency key is required for settlement entries.');
        }

        return DB::transaction(function () use ($shipmentId, $data, $actorId, $businessId, $key) {
            $existing = DB::table('cod_settlements')->where('business_id', $businessId)->where('idempotency_key', $key)->lockForUpdate()->first();
            if ($existing) {
                return (int) $existing->id;
            }
            $shipment = DB::table('shipments')->where('id', $shipmentId)->where('business_id', app(CurrentBusiness::class)->require()->id)->lockForUpdate()->first();
            if (! $shipment) {
                throw new DomainException('Shipment not found in the active business.');
            }
            if (! in_array($data['status'] ?? 'pending', ['pending', 'partially_settled', 'settled', 'disputed'], true)) {
                throw new DomainException('Choose a supported settlement status.');
            }
            $values = [];
            foreach (['collected_amount', 'transferred_amount', 'deductions', 'adjustments'] as $field) {
                $values[$field] = (string) ($data[$field] ?? '0.00');
                if (! preg_match('/^\d{1,10}(\.\d{1,2})?$/', $values[$field])) {
                    throw new DomainException('Settlement amounts must be non-negative decimal amounts.');
                }
            }
            $net = Money::add($values['transferred_amount'], $values['deductions']);
            $net = Money::add($net, $values['adjustments']);
            if (Money::compare($net, $values['collected_amount']) !== 0) {
                throw new DomainException('Transferred amount + deductions + adjustments must equal collected amount.');
            }
            $id = DB::table('cod_settlements')->insertGetId([
                'business_id' => $shipment->business_id, 'shipment_id' => $shipmentId, ...$values,
                'idempotency_key' => $key, 'status' => $data['status'] ?? 'pending', 'reference' => $data['reference'] ?? null,
                'payment_date' => $data['payment_date'] ?? null, 'notes' => $data['notes'] ?? null,
                'created_by' => $actorId, 'created_at' => now(), 'updated_at' => now(),
            ]);

            return $id;
        });
    }
}
