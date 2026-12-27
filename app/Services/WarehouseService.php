<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\User;
use App\Support\BusinessPermissions;
use App\Support\CurrentBusiness;
use Illuminate\Support\Facades\DB;

class WarehouseService
{
    public function create(array $data, User $actor): int
    {
        $businessId = app(CurrentBusiness::class)->require()->id;
        $this->authorize($actor, 'inventory.manage', $businessId);

        return DB::transaction(function () use ($businessId, $data, $actor): int {
            $warehouseId = DB::table('warehouses')->insertGetId([
                'business_id' => $businessId,
                'name' => trim($data['name']),
                'address' => $data['address'] ?? null,
                'contact' => $data['contact'] ?? null,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->audit($businessId, $actor->id, 'warehouse.created', 'warehouse', $warehouseId);

            return $warehouseId;
        });
    }

    public function setActive(int $warehouseId, bool $isActive, User $actor): void
    {
        $businessId = app(CurrentBusiness::class)->require()->id;
        $this->authorize($actor, 'inventory.manage', $businessId);

        DB::transaction(function () use ($businessId, $warehouseId, $isActive, $actor): void {
            $warehouse = DB::table('warehouses')->where('business_id', $businessId)->where('id', $warehouseId)->lockForUpdate()->first();
            if (! $warehouse) {
                throw new DomainException('Warehouse was not found in this business.');
            }
            if (! $isActive && (DB::table('orders')->where('fulfillment_warehouse_id', $warehouseId)->whereNotIn('order_status', ['delivered', 'cancelled', 'returned'])->exists()
                || DB::table('warehouse_stocks')->where('warehouse_id', $warehouseId)->where(fn ($query) => $query->where('on_hand', '>', 0)->orWhere('reserved', '>', 0)->orWhere('quarantined', '>', 0))->exists()
                || DB::table('stock_transfers')->where(fn ($query) => $query->where('source_warehouse_id', $warehouseId)->orWhere('destination_warehouse_id', $warehouseId))->whereIn('status', ['draft', 'in_transit'])->exists())) {
                throw new DomainException('Move its stock, finish its transfers, and clear open orders before deactivating this warehouse.');
            }

            DB::table('warehouses')->where('id', $warehouseId)->update(['is_active' => $isActive, 'updated_at' => now()]);
            $this->audit($businessId, $actor->id, $isActive ? 'warehouse.activated' : 'warehouse.deactivated', 'warehouse', $warehouseId);
        });
    }

    public function adjust(int $warehouseId, int $variantId, int $delta, string $reason, User $actor): void
    {
        $businessId = app(CurrentBusiness::class)->require()->id;
        $this->authorize($actor, 'inventory.manage', $businessId);

        if ($delta === 0) {
            throw new DomainException('Enter a non-zero stock adjustment.');
        }

        DB::transaction(function () use ($businessId, $warehouseId, $variantId, $delta, $reason, $actor): void {
            $warehouse = DB::table('warehouses')->where('business_id', $businessId)->where('id', $warehouseId)->lockForUpdate()->first();
            $variant = ProductVariant::query()->where('business_id', $businessId)->whereKey($variantId)->lockForUpdate()->first();
            if (! $warehouse || ! $warehouse->is_active || ! $variant) {
                throw new DomainException('Choose an active warehouse and a variant owned by this business.');
            }

            $balance = $this->lockBalance($businessId, $warehouseId, $variantId, (int) $variant->stock_quantity);
            $newOnHand = (int) $balance->on_hand + $delta;
            if ($newOnHand < (int) $balance->reserved + (int) $balance->quarantined || $newOnHand > 4294967295) {
                throw new DomainException('Warehouse stock must stay above reserved/quarantined units and within the supported range.');
            }
            if ((int) $variant->stock_quantity + $delta < 0 || (int) $variant->stock_quantity + $delta > 4294967295) {
                throw new DomainException('The adjustment would put total business stock outside the supported range.');
            }

            DB::table('warehouse_stocks')->where('id', $balance->id)->update(['on_hand' => $newOnHand, 'updated_at' => now()]);
            $variant->stock_quantity += $delta;
            $variant->save();
            $movementId = DB::table('stock_movements')->insertGetId([
                'business_id' => $businessId, 'warehouse_id' => $warehouseId, 'product_variant_id' => $variantId,
                'type' => 'adjustment', 'quantity' => $delta, 'reason' => trim($reason), 'reference' => null,
                'actor_id' => $actor->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->audit($businessId, $actor->id, 'inventory.adjusted', 'stock_movement', $movementId);
        });
    }

    /**
     * @param  array<int, array{variant_id: int, quantity: int}>  $items
     */
    public function createTransfer(int $sourceWarehouseId, int $destinationWarehouseId, array $items, string $reason, ?string $reference, User $actor, ?string $idempotencyKey = null): int
    {
        $businessId = app(CurrentBusiness::class)->require()->id;
        $this->authorize($actor, 'inventory.manage', $businessId);

        return DB::transaction(function () use ($businessId, $sourceWarehouseId, $destinationWarehouseId, $items, $reason, $reference, $actor, $idempotencyKey): int {
            if ($idempotencyKey) {
                $existingId = DB::table('stock_transfers')->where('business_id', $businessId)->where('idempotency_key', $idempotencyKey)->value('id');
                if ($existingId) {
                    return (int) $existingId;
                }
            }
            if ($sourceWarehouseId === $destinationWarehouseId || $items === []) {
                throw new DomainException('Choose two different warehouses and at least one variant.');
            }

            $warehouses = DB::table('warehouses')->where('business_id', $businessId)->whereIn('id', [$sourceWarehouseId, $destinationWarehouseId])->lockForUpdate()->get()->keyBy('id');
            if ($warehouses->count() !== 2 || ! $warehouses[$sourceWarehouseId]->is_active || ! $warehouses[$destinationWarehouseId]->is_active) {
                throw new DomainException('Both transfer warehouses must be active and belong to this business.');
            }

            $transferId = DB::table('stock_transfers')->insertGetId([
                'business_id' => $businessId, 'source_warehouse_id' => $sourceWarehouseId,
                'destination_warehouse_id' => $destinationWarehouseId, 'status' => 'draft',
                'reason' => trim($reason), 'reference' => $reference ?: null,
                'idempotency_key' => $idempotencyKey, 'created_by' => $actor->id,
                'created_at' => now(), 'updated_at' => now(),
            ]);

            foreach ($items as $item) {
                $variantId = (int) $item['variant_id'];
                $quantity = (int) $item['quantity'];
                if ($quantity < 1 || $quantity > 4294967295 || ! ProductVariant::query()->where('business_id', $businessId)->whereKey($variantId)->exists()) {
                    throw new DomainException('Transfer items must use positive quantities and variants in this business.');
                }
                DB::table('stock_transfer_items')->insert([
                    'stock_transfer_id' => $transferId, 'product_variant_id' => $variantId,
                    'quantity' => $quantity, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            $this->audit($businessId, $actor->id, 'inventory.transfer_created', 'stock_transfer', $transferId);

            return $transferId;
        });
    }

    public function dispatch(int $transferId, User $actor): void
    {
        $this->transitionTransfer($transferId, $actor, 'draft', 'in_transit', function (object $transfer, int $businessId) use ($actor): void {
            $items = DB::table('stock_transfer_items')->where('stock_transfer_id', $transfer->id)->orderBy('product_variant_id')->get();
            foreach ($items as $item) {
                $variant = ProductVariant::query()->where('business_id', $businessId)->whereKey($item->product_variant_id)->lockForUpdate()->first();
                if (! $variant) {
                    throw new DomainException('A transfer variant is no longer available.');
                }
                $balance = $this->lockBalance($businessId, $transfer->source_warehouse_id, $variant->id, (int) $variant->stock_quantity);
                $available = (int) $balance->on_hand - (int) $balance->reserved - (int) $balance->quarantined;
                if ($available < (int) $item->quantity || (int) $variant->stock_quantity < (int) $item->quantity) {
                    throw new DomainException('There is not enough available stock to dispatch this transfer.');
                }
                DB::table('warehouse_stocks')->where('id', $balance->id)->update(['on_hand' => $balance->on_hand - $item->quantity, 'updated_at' => now()]);
                $variant->stock_quantity -= $item->quantity;
                $variant->save();
                $this->movement($businessId, $transfer->source_warehouse_id, $variant->id, 'transfer_out', -$item->quantity, $transfer->reason, 'transfer:'.$transfer->id, $actor->id);
            }
        });
    }

    public function receive(int $transferId, User $actor): void
    {
        $this->transitionTransfer($transferId, $actor, 'in_transit', 'received', function (object $transfer, int $businessId) use ($actor): void {
            foreach (DB::table('stock_transfer_items')->where('stock_transfer_id', $transfer->id)->orderBy('product_variant_id')->get() as $item) {
                $variant = ProductVariant::query()->where('business_id', $businessId)->whereKey($item->product_variant_id)->lockForUpdate()->first();
                if (! $variant) {
                    throw new DomainException('A transfer variant is no longer available.');
                }
                $balance = $this->lockBalance($businessId, $transfer->destination_warehouse_id, $variant->id, 0);
                DB::table('warehouse_stocks')->where('id', $balance->id)->update(['on_hand' => $balance->on_hand + $item->quantity, 'updated_at' => now()]);
                $variant->stock_quantity += $item->quantity;
                $variant->save();
                $this->movement($businessId, $transfer->destination_warehouse_id, $variant->id, 'transfer_in', $item->quantity, $transfer->reason, 'transfer:'.$transfer->id, $actor->id);
            }
        });
    }

    public function cancelDraft(int $transferId, User $actor): void
    {
        $businessId = app(CurrentBusiness::class)->require()->id;
        $this->authorize($actor, 'inventory.manage', $businessId);
        DB::transaction(function () use ($businessId, $transferId, $actor): void {
            $transfer = DB::table('stock_transfers')->where('business_id', $businessId)->where('id', $transferId)->lockForUpdate()->first();
            if (! $transfer || $transfer->status !== 'draft') {
                throw new DomainException('Only a draft transfer can be cancelled.');
            }
            DB::table('stock_transfers')->where('id', $transferId)->update(['status' => 'cancelled', 'updated_at' => now()]);
            $this->audit($businessId, $actor->id, 'inventory.transfer_cancelled', 'stock_transfer', $transferId);
        });
    }

    private function transitionTransfer(int $transferId, User $actor, string $from, string $to, callable $apply): void
    {
        $businessId = app(CurrentBusiness::class)->require()->id;
        $this->authorize($actor, 'inventory.manage', $businessId);
        DB::transaction(function () use ($transferId, $actor, $businessId, $from, $to, $apply): void {
            $transfer = DB::table('stock_transfers')->where('business_id', $businessId)->where('id', $transferId)->lockForUpdate()->first();
            if (! $transfer || $transfer->status !== $from) {
                throw new DomainException('Transfer status changed. Refresh and retry from its current status.');
            }
            $apply($transfer, $businessId);
            $timestamps = ['updated_at' => now()];
            if ($to === 'in_transit') {
                $timestamps += ['dispatched_by' => $actor->id, 'dispatched_at' => now()];
            } else {
                $timestamps += ['received_by' => $actor->id, 'received_at' => now()];
            }
            DB::table('stock_transfers')->where('id', $transferId)->update(['status' => $to] + $timestamps);
            $this->audit($businessId, $actor->id, 'inventory.transfer_'.$to, 'stock_transfer', $transferId);
        }, 3);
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

    private function movement(int $businessId, int $warehouseId, int $variantId, string $type, int $quantity, string $reason, string $reference, int $actorId): void
    {
        DB::table('stock_movements')->insert([
            'business_id' => $businessId, 'warehouse_id' => $warehouseId, 'product_variant_id' => $variantId,
            'type' => $type, 'quantity' => $quantity, 'reason' => $reason, 'reference' => $reference,
            'actor_id' => $actorId, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function audit(int $businessId, int $actorId, string $action, string $subjectType, int $subjectId): void
    {
        DB::table('business_activity_logs')->insert([
            'business_id' => $businessId, 'user_id' => $actorId, 'action' => $action,
            'subject_type' => $subjectType, 'subject_id' => $subjectId, 'created_at' => now(),
        ]);
    }

    private function authorize(User $actor, string $permission, int $businessId): void
    {
        abort_unless(app(BusinessPermissions::class)->allows($actor, $permission, $businessId), 403);
    }
}
