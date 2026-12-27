<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\Order;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\DB;

class StockService
{
    public function assertAvailable(Order $order): void
    {
        $this->assertItemsAvailable($this->orderQuantities($order), $order->fulfillment_warehouse_id, (int) $order->business_id);
    }

    public function deduct(Order $order): void
    {
        $businessId = (int) $order->business_id;
        $warehouseId = $this->warehouseId($businessId, $order->fulfillment_warehouse_id);
        $warehouse = DB::table('warehouses')->where('business_id', $businessId)->where('id', $warehouseId)->lockForUpdate()->first();
        if (! $warehouse || ! $warehouse->is_active) {
            throw new DomainException('Select an active fulfilment warehouse before confirming this order.');
        }

        foreach ($this->orderQuantities($order) as $variantId => $quantity) {
            $variant = $this->lockVariant($variantId, $businessId);
            $balance = $this->lockBalance($businessId, $warehouseId, $variantId, (int) $variant->stock_quantity);
            $available = (int) $balance->on_hand - (int) $balance->reserved - (int) $balance->quarantined;
            if ($available < $quantity) {
                $variant->loadMissing('product');
                throw new DomainException("Not enough available stock in the selected warehouse for {$variant->product->name} ({$variant->label()}). Available: {$available}.");
            }
            if ((int) $variant->stock_quantity < $quantity) {
                throw new DomainException('Business-wide stock is lower than the selected warehouse balance. Refresh inventory before confirming.');
            }

            DB::table('warehouse_stocks')->where('id', $balance->id)->update(['on_hand' => $balance->on_hand - $quantity, 'updated_at' => now()]);
            $variant->stock_quantity -= $quantity;
            $variant->save();
            $this->movement($businessId, $warehouseId, $variantId, 'order_deduction', -$quantity, 'Confirmed order', 'order:'.$order->id, auth()->id());
        }
    }

    public function restore(Order $order): void
    {
        $businessId = (int) $order->business_id;
        $warehouseId = $this->warehouseId($businessId, $order->fulfillment_warehouse_id);
        foreach ($this->orderQuantities($order) as $variantId => $quantity) {
            $variant = ProductVariant::query()->where('business_id', $businessId)->whereKey($variantId)->lockForUpdate()->first();
            if (! $variant) {
                continue;
            }
            $balance = $this->lockBalance($businessId, $warehouseId, $variantId, (int) $variant->stock_quantity);
            DB::table('warehouse_stocks')->where('id', $balance->id)->update(['on_hand' => $balance->on_hand + $quantity, 'updated_at' => now()]);
            $variant->stock_quantity += $quantity;
            $variant->save();
            $this->movement($businessId, $warehouseId, $variantId, 'order_restore', $quantity, 'Order cancelled', 'order:'.$order->id, auth()->id());
        }
    }

    /**
     * @param  array<int, array{product_variant_id: int, quantity: int}>  $items
     */
    public function assertItemsAvailable(array $items, ?int $warehouseId = null, ?int $businessId = null): void
    {
        $businessId ??= app(\App\Support\CurrentBusiness::class)->require()->id;
        $warehouseId = $this->warehouseId($businessId, $warehouseId);
        $warehouse = DB::table('warehouses')->where('business_id', $businessId)->where('id', $warehouseId)->first();
        if (! $warehouse || ! $warehouse->is_active) {
            throw new DomainException('Choose an active fulfilment warehouse.');
        }

        foreach ($this->sumItems($items) as $variantId => $quantity) {
            $variant = $this->lockVariant($variantId, $businessId);
            $balance = $this->lockBalance($businessId, $warehouseId, $variantId, (int) $variant->stock_quantity);
            $available = (int) $balance->on_hand - (int) $balance->reserved - (int) $balance->quarantined;
            if ($available < $quantity) {
                $variant->loadMissing('product');
                throw new DomainException("Not enough available stock in {$warehouse->name} for {$variant->product->name} ({$variant->label()}). Available: {$available}.");
            }
        }
    }

    /**
     * @return array<int, int>
     */
    private function orderQuantities(Order $order): array
    {
        $order->loadMissing('items');

        return $this->sumItems($order->items->map(fn ($item): array => [
            'product_variant_id' => (int) $item->product_variant_id,
            'quantity' => (int) $item->quantity,
        ])->all());
    }

    /**
     * @param  array<int, array{product_variant_id: int|null, quantity: int}>  $items
     * @return array<int, int>
     */
    private function sumItems(array $items): array
    {
        $totals = [];
        foreach ($items as $item) {
            $variantId = $item['product_variant_id'] ?? null;
            if (! $variantId || (int) $item['quantity'] < 1) {
                throw new DomainException('Every stock operation must use a valid variant and positive quantity.');
            }
            $totals[$variantId] = ($totals[$variantId] ?? 0) + (int) $item['quantity'];
        }

        return $totals;
    }

    private function lockVariant(int $variantId, int $businessId): ProductVariant
    {
        $variant = ProductVariant::query()->where('business_id', $businessId)->whereKey($variantId)->lockForUpdate()->first();
        if (! $variant) {
            throw new DomainException('A selected product variant is no longer available in this business.');
        }

        return $variant;
    }

    private function warehouseId(int $businessId, ?int $requestedWarehouseId): int
    {
        $id = $requestedWarehouseId ?? DB::table('warehouses')->where('business_id', $businessId)->orderBy('id')->value('id');
        if (! $id || ! DB::table('warehouses')->where('business_id', $businessId)->where('id', $id)->exists()) {
            throw new DomainException('This business needs an active warehouse before stock can be used.');
        }

        return (int) $id;
    }

    private function lockBalance(int $businessId, int $warehouseId, int $variantId, int $initialOnHand): object
    {
        $balance = DB::table('warehouse_stocks')->where('business_id', $businessId)->where('warehouse_id', $warehouseId)->where('product_variant_id', $variantId)->lockForUpdate()->first();
        if ($balance) {
            return $balance;
        }
        $id = DB::table('warehouse_stocks')->insertGetId([
            'business_id' => $businessId, 'warehouse_id' => $warehouseId, 'product_variant_id' => $variantId,
            'on_hand' => $initialOnHand, 'reserved' => 0, 'quarantined' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return DB::table('warehouse_stocks')->where('id', $id)->lockForUpdate()->first();
    }

    private function movement(int $businessId, int $warehouseId, int $variantId, string $type, int $quantity, string $reason, string $reference, ?int $actorId): void
    {
        DB::table('stock_movements')->insert([
            'business_id' => $businessId, 'warehouse_id' => $warehouseId, 'product_variant_id' => $variantId,
            'type' => $type, 'quantity' => $quantity, 'reason' => $reason, 'reference' => $reference,
            'actor_id' => $actorId, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
