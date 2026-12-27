<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\Order;
use App\Support\CurrentBusiness;
use Illuminate\Support\Facades\DB;

class ShipmentService
{
    public function recordManual(Order $order, string $courier, ?string $trackingNumber, ?string $trackingUrl, ?string $reference, ?string $actorId): int
    {
        return DB::transaction(function () use ($order, $courier, $trackingNumber, $trackingUrl, $reference, $actorId) {
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (DB::table('shipments')->where('business_id', $lockedOrder->business_id)->where('order_id', $lockedOrder->id)->whereNotIn('status', ['cancelled', 'failed'])->exists()) {
                throw new DomainException('This order already has an active shipment. Cancel it before recording a replacement.');
            }
            $expectedCod = $lockedOrder->payment_method === 'cod' ? $lockedOrder->outstanding() : '0.00';
            $id = DB::table('shipments')->insertGetId([
                'business_id' => $lockedOrder->business_id, 'order_id' => $lockedOrder->id, 'courier' => $courier,
                'source' => 'manual', 'tracking_number' => $trackingNumber, 'tracking_url' => $trackingUrl,
                'booking_reference' => $reference, 'status' => 'recorded', 'expected_cod' => $expectedCod,
                'created_by' => $actorId, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('shipment_events')->insert(['business_id' => $lockedOrder->business_id, 'shipment_id' => $id, 'status' => 'recorded', 'description' => 'Shipment recorded manually; no courier API booking was made.', 'source' => 'manual', 'created_by' => $actorId, 'occurred_at' => now()]);

            return $id;
        });
    }

    public function updateManualStatus(int $shipmentId, string $status, ?string $description, int $actorId): void
    {
        $businessId = app(CurrentBusiness::class)->require()->id;
        if (! in_array($status, ['booked', 'picked_up', 'in_transit', 'out_for_delivery', 'delivered', 'returned', 'cancelled', 'failed'], true)) {
            throw new DomainException('Choose a supported shipment status.');
        }
        DB::transaction(function () use ($businessId, $shipmentId, $status, $description, $actorId) {
            $shipment = DB::table('shipments')->where('id', $shipmentId)->where('business_id', $businessId)->lockForUpdate()->first();
            if (! $shipment || $shipment->source !== 'manual') {
                throw new DomainException('Only a manual shipment can be updated here.');
            }
            if ($shipment->status === 'cancelled' || $shipment->status === 'delivered') {
                throw new DomainException('This shipment is already in a final state.');
            }
            if ($shipment->status === $status) {
                return;
            }
            DB::table('shipments')->where('id', $shipmentId)->update(['status' => $status, 'updated_at' => now()]);
            DB::table('shipment_events')->insert([
                'business_id' => $businessId, 'shipment_id' => $shipmentId, 'status' => $status,
                'description' => $description ?: 'Status manually entered by merchant; not verified by the courier.',
                'source' => 'manual', 'idempotency_key' => hash('sha256', $shipmentId.'|'.$status),
                'created_by' => $actorId, 'occurred_at' => now(),
            ]);
        });
    }
}
