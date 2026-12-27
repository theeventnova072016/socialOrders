<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Exceptions\DomainException;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\OrderService;
use App\Services\WarehouseService;
use App\Support\CurrentBusiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\CreatesMerchant;
use Tests\TestCase;

class WarehouseManagementTest extends TestCase
{
    use CreatesMerchant, RefreshDatabase;

    public function test_transfer_dispatch_and_receipt_move_stock_once_and_keep_an_audit_trail(): void
    {
        [$owner, $business] = $this->createMerchant();
        app(CurrentBusiness::class)->set($business);
        [$sourceId, $destinationId, $variant] = $this->inventory($business->id, 10);
        $service = app(WarehouseService::class);
        $transferId = $service->createTransfer($sourceId, $destinationId, [['variant_id' => $variant->id, 'quantity' => 4]], 'Restock second site', 'MOVE-1', $owner, 'warehouse-transfer-test');

        $service->dispatch($transferId, $owner);
        $this->assertSame(6, (int) DB::table('warehouse_stocks')->where('warehouse_id', $sourceId)->value('on_hand'));
        $this->assertSame(6, (int) ProductVariant::query()->whereKey($variant->id)->value('stock_quantity'));
        $service->receive($transferId, $owner);

        $this->assertSame(4, (int) DB::table('warehouse_stocks')->where('warehouse_id', $destinationId)->value('on_hand'));
        $this->assertSame(10, (int) ProductVariant::query()->whereKey($variant->id)->value('stock_quantity'));
        $this->assertDatabaseHas('stock_transfers', ['id' => $transferId, 'status' => 'received']);
        $this->assertDatabaseHas('stock_movements', ['reference' => 'transfer:'.$transferId, 'type' => 'transfer_out', 'quantity' => -4]);
        $this->assertDatabaseHas('stock_movements', ['reference' => 'transfer:'.$transferId, 'type' => 'transfer_in', 'quantity' => 4]);

        $this->expectException(DomainException::class);
        $service->receive($transferId, $owner);
    }

    public function test_order_confirmation_deducts_from_selected_warehouse_and_cancellation_restores_it(): void
    {
        [$owner, $business] = $this->createMerchant();
        app(CurrentBusiness::class)->set($business);
        [$sourceId, $destinationId, $variant] = $this->inventory($business->id, 10, 5, 5);
        $data = [
            'customer_name' => 'Warehouse Customer', 'customer_phone' => '03001234567', 'customer_city' => 'Lahore',
            'customer_address' => 'Test Address', 'delivery_address' => 'Test Address', 'order_source' => 'other',
            'order_date' => now()->toDateString(), 'payment_method' => 'cod', 'discount' => '0.00',
            'delivery_charges' => '0.00', 'fulfillment_warehouse_id' => $destinationId,
            'items' => [['variant_id' => $variant->id, 'quantity' => 3]],
        ];

        $orders = app(OrderService::class);
        $order = $orders->create($data, $owner);
        $this->assertSame($destinationId, (int) $order->fulfillment_warehouse_id);
        $order = $orders->transition($order, OrderStatus::Confirmed, $owner);
        $this->assertSame(2, (int) DB::table('warehouse_stocks')->where('warehouse_id', $destinationId)->value('on_hand'));
        $this->assertSame(5, (int) DB::table('warehouse_stocks')->where('warehouse_id', $sourceId)->value('on_hand'));

        $orders->transition($order, OrderStatus::Cancelled, $owner);
        $this->assertSame(5, (int) DB::table('warehouse_stocks')->where('warehouse_id', $destinationId)->value('on_hand'));
        $this->assertSame(10, (int) ProductVariant::query()->whereKey($variant->id)->value('stock_quantity'));
    }

    public function test_transfer_operations_are_tenant_scoped_and_viewers_cannot_change_inventory(): void
    {
        [$owner, $business] = $this->createMerchant();
        [, $otherBusiness] = $this->createMerchant(['name' => 'Another shop']);
        app(CurrentBusiness::class)->set($business);
        [$sourceId, $destinationId, $variant] = $this->inventory($business->id, 3);
        $otherSourceId = DB::table('warehouses')->insertGetId(['business_id' => $otherBusiness->id, 'name' => 'Outside', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $service = app(WarehouseService::class);

        try {
            $service->createTransfer($sourceId, $otherSourceId, [['variant_id' => $variant->id, 'quantity' => 1]], 'Cross tenant attempt', null, $owner);
            $this->fail('Cross-business warehouse transfer unexpectedly succeeded.');
        } catch (DomainException) {
            $this->assertDatabaseCount('stock_transfers', 0);
        }

        $viewer = User::factory()->create();
        $business->members()->attach($viewer->id, ['role' => 'viewer', 'is_active' => true]);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $service->adjust($sourceId, $variant->id, 1, 'Unauthorized change', $viewer);
    }

    /**
     * @return array{0: int, 1: int, 2: ProductVariant}
     */
    private function inventory(int $businessId, int $total, int $sourceStock = 10, int $destinationStock = 0): array
    {
        $sourceId = DB::table('warehouses')->insertGetId(['business_id' => $businessId, 'name' => 'Main', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $destinationId = DB::table('warehouses')->insertGetId(['business_id' => $businessId, 'name' => 'Second', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $product = Product::create(['business_id' => $businessId, 'name' => 'Test Product', 'sku' => 'WAREHOUSE-1', 'base_price' => '100.00', 'status' => 'active']);
        $variant = ProductVariant::create(['business_id' => $businessId, 'product_id' => $product->id, 'sku' => 'WAREHOUSE-V1', 'size' => 'M', 'color' => 'Black', 'stock_quantity' => $total, 'status' => 'active']);
        foreach ([[$sourceId, $sourceStock], [$destinationId, $destinationStock]] as [$warehouseId, $stock]) {
            DB::table('warehouse_stocks')->insert(['business_id' => $businessId, 'warehouse_id' => $warehouseId, 'product_variant_id' => $variant->id, 'on_hand' => $stock, 'reserved' => 0, 'quarantined' => 0, 'created_at' => now(), 'updated_at' => now()]);
        }

        return [$sourceId, $destinationId, $variant];
    }
}
