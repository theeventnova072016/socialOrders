<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Exceptions\DomainException;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\CodSettlementService;
use App\Services\ReturnService;
use App\Services\ShipmentService;
use App\Support\CurrentBusiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\CreatesMerchant;
use Tests\TestCase;

class PhaseTwoOperationsTest extends TestCase
{
    use CreatesMerchant, RefreshDatabase;

    public function test_manual_shipment_is_truthful_and_cod_entries_are_idempotent_and_separate(): void
    {
        [$owner, $business] = $this->createMerchant();
        app(CurrentBusiness::class)->set($business);
        $order = $this->makeOrder($business->id, $owner->id);
        $shipments = app(ShipmentService::class);
        $shipmentId = $shipments->recordManual($order, 'Example Courier', 'TRK-1', null, null, (string) $owner->id);

        $this->assertDatabaseHas('shipments', ['id' => $shipmentId, 'source' => 'manual', 'status' => 'recorded', 'expected_cod' => '100.00']);
        $this->assertDatabaseHas('shipment_events', ['shipment_id' => $shipmentId, 'source' => 'manual']);
        $this->assertDatabaseCount('payments', 0);
        $this->expectException(DomainException::class);
        $shipments->recordManual($order, 'Example Courier', 'TRK-1', null, null, (string) $owner->id);
    }

    public function test_cod_settlement_idempotency_does_not_create_an_order_payment(): void
    {
        [$owner, $business] = $this->createMerchant();
        app(CurrentBusiness::class)->set($business);
        $order = $this->makeOrder($business->id, $owner->id);
        $shipmentId = app(ShipmentService::class)->recordManual($order, 'Example Courier', null, null, null, (string) $owner->id);
        $service = app(CodSettlementService::class);
        $data = ['collected_amount' => '100.00', 'transferred_amount' => '90.00', 'deductions' => '10.00', 'adjustments' => '0.00', 'status' => 'settled', 'idempotency_key' => 'test-settlement-one'];
        $firstId = $service->record($shipmentId, $data, $owner->id);
        $secondId = $service->record($shipmentId, [...$data, 'transferred_amount' => '0.00'], $owner->id);

        $this->assertSame($firstId, $secondId);
        $this->assertDatabaseCount('cod_settlements', 1);
        $this->assertDatabaseCount('payments', 0);
        $this->assertSame('0.00', (string) $order->fresh()->amount_paid);
    }

    public function test_return_request_is_idempotent_and_resalable_stock_is_restored_once(): void
    {
        [$owner, $business] = $this->createMerchant();
        app(CurrentBusiness::class)->set($business);
        $order = $this->makeOrder($business->id, $owner->id, withItem: true);
        $item = $order->items()->firstOrFail();
        $warehouseId = DB::table('warehouses')->insertGetId(['business_id' => $business->id, 'name' => 'Main warehouse', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('warehouse_stocks')->insert(['business_id' => $business->id, 'warehouse_id' => $warehouseId, 'product_variant_id' => $item->product_variant_id, 'on_hand' => 5, 'reserved' => 0, 'quarantined' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $service = app(ReturnService::class);
        $line = ['order_item_id' => $item->id, 'quantity' => 1];
        $returnId = $service->create($order, [$line], 'Wrong size', $owner->id, 'return', 'return-request-test');
        $this->assertSame($returnId, $service->create($order, [$line], 'Wrong size', $owner->id, 'return', 'return-request-test'));
        $this->assertDatabaseCount('return_requests', 1);
        DB::table('return_requests')->where('id', $returnId)->update(['status' => 'approved']);
        $returnItemId = DB::table('return_items')->where('return_request_id', $returnId)->value('id');
        $inspection = [$returnItemId => ['status' => 'resalable', 'restock' => true, 'reason' => 'Inspected and sellable']];
        $service->receiveAndInspect($returnId, $inspection, $owner->id);

        $this->assertSame(6, (int) ProductVariant::query()->whereKey($item->product_variant_id)->value('stock_quantity'));
        $this->assertSame(6, (int) DB::table('warehouse_stocks')->where('warehouse_id', $warehouseId)->value('on_hand'));
        $this->expectException(DomainException::class);
        $service->receiveAndInspect($returnId, $inspection, $owner->id);
    }

    public function test_manual_tracking_history_does_not_change_order_status_and_repeated_status_is_ignored(): void
    {
        [$owner, $business] = $this->createMerchant();
        app(CurrentBusiness::class)->set($business);
        $order = $this->makeOrder($business->id, $owner->id);
        $shipmentId = app(ShipmentService::class)->recordManual($order, 'Example Courier', null, null, null, (string) $owner->id);
        $shipments = app(ShipmentService::class);
        $shipments->updateManualStatus($shipmentId, 'in_transit', null, $owner->id);
        $shipments->updateManualStatus($shipmentId, 'in_transit', null, $owner->id);

        $this->assertSame(OrderStatus::Confirmed, $order->fresh()->order_status);
        $this->assertDatabaseHas('shipments', ['id' => $shipmentId, 'status' => 'in_transit']);
        $this->assertDatabaseCount('shipment_events', 2);
    }

    public function test_return_quantity_cannot_exceed_the_original_order_item(): void
    {
        [$owner, $business] = $this->createMerchant();
        app(CurrentBusiness::class)->set($business);
        $order = $this->makeOrder($business->id, $owner->id, withItem: true);
        $item = $order->items()->firstOrFail();

        $this->expectException(DomainException::class);
        app(ReturnService::class)->create($order, [['order_item_id' => $item->id, 'quantity' => 2]], 'Too many', $owner->id, 'return', 'too-many-items');
    }

    private function makeOrder(int $businessId, int $ownerId, bool $withItem = false): Order
    {
        $customer = Customer::create(['business_id' => $businessId, 'name' => 'Test Customer', 'phone' => '03001234567', 'normalized_phone' => '923001234567', 'city' => 'Lahore', 'address' => 'Test address']);
        $order = Order::create([
            'business_id' => $businessId, 'customer_id' => $customer->id, 'order_number' => 'TEST-'.uniqid(),
            'order_source' => 'whatsapp', 'order_date' => now()->toDateString(), 'subtotal' => '100.00', 'discount' => '0.00',
            'delivery_charges' => '0.00', 'total' => '100.00', 'amount_paid' => '0.00', 'payment_method' => 'cod',
            'payment_status' => 'unpaid', 'order_status' => OrderStatus::Confirmed, 'delivery_address' => 'Test address', 'inventory_applied' => false,
        ]);
        if ($withItem) {
            $product = Product::create(['business_id' => $businessId, 'name' => 'Test Shirt', 'sku' => 'T-1', 'base_price' => '100.00', 'status' => 'active']);
            $variant = ProductVariant::create(['business_id' => $businessId, 'product_id' => $product->id, 'size' => 'M', 'color' => 'Black', 'stock_quantity' => 5, 'status' => 'active']);
            OrderItem::create(['business_id' => $businessId, 'order_id' => $order->id, 'product_id' => $product->id, 'product_variant_id' => $variant->id, 'product_name_snapshot' => 'Test Shirt', 'variant_description_snapshot' => 'M / Black', 'quantity' => 1, 'unit_price' => '100.00', 'subtotal' => '100.00']);
        }

        return $order;
    }
}
