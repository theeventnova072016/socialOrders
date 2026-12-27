<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Support\CurrentBusiness;
use Illuminate\Support\Facades\DB;

class ReturnService
{
    public function create(Order $order, array $items, string $reason, int $actorId, string $type, string $idempotencyKey): int
    {
        if (! in_array($type, ['return', 'exchange'], true) || trim($reason) === '' || $items === [] || $idempotencyKey === '') {
            throw new DomainException('Return details are incomplete.');
        }

        return DB::transaction(function () use ($order, $items, $reason, $actorId, $type, $idempotencyKey) {
            $existing = DB::table('return_requests')->where('business_id', $order->business_id)->where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();
            if ($existing) {
                return (int) $existing->id;
            }
            $order->loadMissing('items');
            $counts = [];
            foreach ($order->items as $item) {
                $counts[$item->id] = $item->quantity;
            }
            foreach ($items as $line) {
                $itemId = (int) ($line['order_item_id'] ?? 0);
                $quantity = (int) ($line['quantity'] ?? 0);
                if (! isset($counts[$itemId]) || $quantity < 1) {
                    throw new DomainException('A returned item or quantity is invalid.');
                }
                $already = DB::table('return_items')->join('return_requests', 'return_requests.id', '=', 'return_items.return_request_id')->where('return_items.order_item_id', $itemId)->where('return_requests.status', '!=', 'rejected')->sum('return_items.quantity');
                if ($already + $quantity > $counts[$itemId]) {
                    throw new DomainException('Returned quantity exceeds the quantity eligible from the original order.');
                }
                $replacementId = $line['replacement_variant_id'] ?? null;
                if ($type === 'exchange' && ! $replacementId) {
                    throw new DomainException('Choose an active replacement variant for each exchange item.');
                }
                if ($replacementId && ! ProductVariant::query()->where('business_id', $order->business_id)->where('status', 'active')->whereKey($replacementId)->exists()) {
                    throw new DomainException('A replacement variant is unavailable in this business catalogue.');
                }
            }
            $id = DB::table('return_requests')->insertGetId(['business_id' => $order->business_id, 'order_id' => $order->id, 'type' => $type, 'status' => 'requested', 'reason' => $reason, 'idempotency_key' => $idempotencyKey, 'created_by' => $actorId, 'created_at' => now(), 'updated_at' => now()]);
            foreach ($items as $line) {
                DB::table('return_items')->insert(['business_id' => $order->business_id, 'return_request_id' => $id, 'order_item_id' => $line['order_item_id'], 'replacement_variant_id' => $line['replacement_variant_id'] ?? null, 'quantity' => $line['quantity'], 'created_at' => now(), 'updated_at' => now()]);
            }

            return $id;
        });
    }

    public function receiveAndInspect(int $requestId, array $inspection, int $actorId): void
    {
        DB::transaction(function () use ($requestId, $inspection, $actorId) {
            $businessId = app(CurrentBusiness::class)->require()->id;
            $request = DB::table('return_requests')->where('id', $requestId)->where('business_id', $businessId)->lockForUpdate()->first();
            if (! $request || $request->status !== 'approved') {
                throw new DomainException('Only an approved return can be received.');
            }
            DB::table('return_requests')->where('id', $requestId)->update(['status' => 'received', 'received_by' => $actorId, 'received_at' => now(), 'updated_at' => now()]);
            $lines = DB::table('return_items')->where('return_request_id', $requestId)->lockForUpdate()->get();
            foreach ($lines as $line) {
                $decision = $inspection[$line->id] ?? ['status' => 'damaged', 'restock' => false, 'reason' => 'Not eligible for resale'];
                $eligible = ($decision['status'] ?? '') === 'resalable' && (bool) ($decision['restock'] ?? false);
                if ($eligible && ! $line->restocked) {
                    $item = DB::table('order_items')->where('id', $line->order_item_id)->first();
                    if (! $item?->product_variant_id) {
                        throw new DomainException('Cannot restock an item without its original variant.');
                    }
                    $variant = ProductVariant::query()->whereKey($item->product_variant_id)->lockForUpdate()->firstOrFail();
                    $variant->increment('stock_quantity', $line->quantity);
                    $warehouseId = DB::table('orders')->where('business_id', $businessId)->where('id', $request->order_id)->value('fulfillment_warehouse_id')
                        ?? DB::table('warehouses')->where('business_id', $businessId)->orderBy('id')->value('id');
                    if (! $warehouseId) {
                        throw new DomainException('A warehouse is required before returned stock can be restocked.');
                    }
                    $balance = DB::table('warehouse_stocks')->where('warehouse_id', $warehouseId)->where('product_variant_id', $variant->id)->lockForUpdate()->first();
                    if ($balance) {
                        DB::table('warehouse_stocks')->where('id', $balance->id)->update(['on_hand' => $balance->on_hand + $line->quantity, 'updated_at' => now()]);
                    } else {
                        DB::table('warehouse_stocks')->insert(['business_id' => $businessId, 'warehouse_id' => $warehouseId, 'product_variant_id' => $variant->id, 'on_hand' => $line->quantity, 'reserved' => 0, 'quarantined' => 0, 'created_at' => now(), 'updated_at' => now()]);
                    }
                    DB::table('stock_movements')->insert(['business_id' => $businessId, 'warehouse_id' => $warehouseId, 'product_variant_id' => $variant->id, 'type' => 'return_restock', 'quantity' => $line->quantity, 'reason' => (string) ($decision['reason'] ?? 'Inspected return restock'), 'reference' => 'return:'.$requestId, 'actor_id' => $actorId, 'created_at' => now(), 'updated_at' => now()]);
                }
                DB::table('return_items')->where('id', $line->id)->update(['inspection_status' => $decision['status'] ?? 'damaged', 'restocked' => $eligible, 'restock_reason' => $decision['reason'] ?? null, 'updated_at' => now()]);
            }
        });
    }

    public function complete(int $requestId, int $actorId): void
    {
        DB::transaction(function () use ($requestId, $actorId) {
            $businessId = app(CurrentBusiness::class)->require()->id;
            $request = DB::table('return_requests')->where('id', $requestId)->where('business_id', $businessId)->lockForUpdate()->first();
            if (! $request || $request->status !== 'received') {
                throw new DomainException('Only a received and inspected return can be completed.');
            }
            if (DB::table('return_items')->where('return_request_id', $requestId)->where('inspection_status', 'pending')->exists()) {
                throw new DomainException('Inspect every returned item before completing this request.');
            }
            DB::table('return_requests')->where('id', $requestId)->update(['status' => 'completed', 'completed_at' => now(), 'updated_at' => now()]);
            DB::table('business_activity_logs')->insert(['business_id' => $businessId, 'user_id' => $actorId, 'action' => 'return.completed', 'subject_type' => 'return_request', 'subject_id' => $requestId, 'created_at' => now()]);
        });
    }
}
