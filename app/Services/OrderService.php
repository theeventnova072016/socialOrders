<?php

namespace App\Services;

use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Exceptions\DomainException;
use App\Models\Business;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\User;
use App\Support\CurrentBusiness;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

class OrderService
{
    public function __construct(
        private CustomerService $customers,
        private StockService $stock,
        private PaymentService $payments,
    ) {}

    public function create(array $data, User $actor): Order
    {
        return DB::transaction(function () use ($data, $actor): Order {
            $business = app(CurrentBusiness::class)->require();
            $business->newQuery()->whereKey($business->id)->lockForUpdate()->first();
            app(PlanEntitlementService::class)->assertCanCreate($business->id, 'order');
            $this->assertEnums($data);

            $customer = $this->customers->resolveForOrder($data);
            $priced = $this->priceItems($data['items'] ?? []);
            $totals = $this->totals($priced, $data['discount'] ?? '0', $data['delivery_charges'] ?? '0');
            $status = OrderStatus::from($data['order_status'] ?? OrderStatus::Pending->value);
            $fulfillmentWarehouseId = $this->fulfillmentWarehouseId($business->id, $data['fulfillment_warehouse_id'] ?? null);

            if (! in_array($status, [OrderStatus::Pending, OrderStatus::Confirmed], true)) {
                throw new DomainException('A new order can only start as pending or confirmed.');
            }

            if ($status === OrderStatus::Confirmed) {
                $this->stock->assertItemsAvailable($priced, $fulfillmentWarehouseId, $business->id);
            }

            $order = Order::create([
                'fulfillment_warehouse_id' => $fulfillmentWarehouseId,
                'customer_id' => $customer->id,
                'order_number' => $this->nextNumber($business->id, $business->timezone),
                'order_source' => $data['order_source'],
                'order_date' => $data['order_date'],
                'subtotal' => $totals['subtotal'],
                'discount' => $totals['discount'],
                'delivery_charges' => $totals['delivery_charges'],
                'total' => $totals['total'],
                'amount_paid' => '0.00',
                'payment_method' => $data['payment_method'],
                'payment_status' => PaymentStatus::Unpaid,
                'order_status' => $status,
                'delivery_address' => trim($data['delivery_address']),
                'original_customer_message' => $data['original_customer_message'] ?? null,
                'notes' => $data['notes'] ?? null,
                'stock_deducted_at' => null,
            ]);

            foreach ($priced as $item) {
                $order->items()->create($item);
            }

            $this->recordStatus($order, null, $status, $actor, null);

            if ($status === OrderStatus::Confirmed) {
                $order->load('items');
                $this->stock->deduct($order);
                $order->stock_deducted_at = now();
                $order->save();
            }

            return $order->fresh(['items', 'customer']);
        });
    }

    public function update(Order $order, array $data): Order
    {
        return DB::transaction(function () use ($order, $data): Order {
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! $order->detailsAreEditable()) {
                throw new DomainException('Cancelled and returned orders cannot be edited.');
            }

            if (! $order->itemsAreEditable()) {
                $order->update([
                    'delivery_address' => trim($data['delivery_address'] ?? $order->delivery_address),
                    'notes' => $data['notes'] ?? $order->notes,
                ]);

                return $order->fresh(['items', 'customer']);
            }

            $this->assertEnums($data);

            $customer = $this->customers->resolveForOrder($data);
            $priced = $this->priceItems($data['items'] ?? []);
            $totals = $this->totals($priced, $data['discount'] ?? '0', $data['delivery_charges'] ?? '0');
            $fulfillmentWarehouseId = $this->fulfillmentWarehouseId((int) $order->business_id, $data['fulfillment_warehouse_id'] ?? $order->fulfillment_warehouse_id);

            if (Money::compare((string) $order->amount_paid, $totals['total']) === 1) {
                throw new DomainException('The new total is lower than the amount already paid.');
            }

            $this->replaceItems($order, $priced);

            $order->fill([
                'fulfillment_warehouse_id' => $fulfillmentWarehouseId,
                'customer_id' => $customer->id,
                'order_source' => $data['order_source'],
                'order_date' => $data['order_date'],
                'subtotal' => $totals['subtotal'],
                'discount' => $totals['discount'],
                'delivery_charges' => $totals['delivery_charges'],
                'total' => $totals['total'],
                'payment_method' => $data['payment_method'],
                'delivery_address' => trim($data['delivery_address']),
                'notes' => $data['notes'] ?? null,
            ])->save();

            $this->payments->syncStatus($order->fresh());

            return $order->fresh(['items', 'customer']);
        });
    }

    public function transition(Order $order, OrderStatus $to, User $actor, ?string $notes = null): Order
    {
        return DB::transaction(function () use ($order, $to, $actor, $notes): Order {
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $from = $order->order_status;

            if ($from === $to) {
                throw new DomainException('The order is already in that status.');
            }

            if (! $from->canTransitionTo($to)) {
                throw new DomainException("Cannot change an order from {$from->label()} to {$to->label()}.");
            }

            if ($to === OrderStatus::Confirmed && ! $order->stockIsDeducted()) {
                $order->load('items');
                $this->stock->deduct($order);
                $order->stock_deducted_at = now();
            }

            if ($to === OrderStatus::Cancelled && $order->stockIsDeducted()) {
                $order->load('items');
                $this->stock->restore($order);
                $order->stock_deducted_at = null;
            }

            $order->order_status = $to;
            $order->save();
            $this->recordStatus($order, $from, $to, $actor, $notes);

            return $order->fresh(['items', 'statusHistories.actor']);
        });
    }

    public function addNote(Order $order, ?string $notes): Order
    {
        $order->update(['notes' => $notes ?: null]);

        return $order;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    private function priceItems(array $items): array
    {
        if ($items === []) {
            throw new DomainException('Add at least one product to the order.');
        }

        $priced = [];

        foreach ($items as $item) {
            $quantity = $item['quantity'] ?? 0;

            if (! preg_match('/^[1-9]\d*$/', (string) $quantity)) {
                throw new DomainException('Item quantity must be at least 1.');
            }

            if ((int) $quantity > 4294967295) {
                throw new DomainException('Item quantity is larger than the supported maximum.');
            }

            $variant = ProductVariant::query()->with('product')->find($item['variant_id'] ?? $item['product_variant_id'] ?? null);

            if (! $variant || ! $variant->product) {
                throw new DomainException('Choose a valid product variant.');
            }

            if ($variant->status !== 'active' || $variant->product->status !== 'active') {
                throw new DomainException("{$variant->product->name} ({$variant->label()}) is inactive.");
            }

            $unitPrice = ($item['unit_price'] ?? '') === ''
                ? $variant->sellingPrice()
                : Money::of($item['unit_price']);

            $priced[] = [
                'product_id' => $variant->product_id,
                'product_variant_id' => $variant->id,
                'product_name_snapshot' => $variant->product->name,
                'variant_description_snapshot' => $variant->label(),
                'sku_snapshot' => $variant->sku ?: $variant->product->sku,
                'quantity' => (int) $quantity,
                'unit_price' => $unitPrice,
                'subtotal' => Money::mul($unitPrice, (string) $quantity),
            ];
        }

        return $priced;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array{subtotal: string, discount: string, delivery_charges: string, total: string}
     */
    private function totals(array $items, mixed $discount, mixed $delivery): array
    {
        $subtotal = '0.00';

        foreach ($items as $item) {
            $subtotal = Money::add($subtotal, $item['subtotal']);
        }

        $discount = Money::of($discount ?: '0');
        $delivery = Money::of($delivery ?: '0');

        if (Money::compare($discount, $subtotal) === 1) {
            throw new DomainException('Discount cannot be greater than the item subtotal.');
        }

        return [
            'subtotal' => $subtotal,
            'discount' => $discount,
            'delivery_charges' => $delivery,
            'total' => Money::add(Money::sub($subtotal, $discount), $delivery),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $priced
     */
    private function replaceItems(Order $order, array $priced): void
    {
        $order->items()->delete();

        foreach ($priced as $item) {
            $order->items()->create($item);
        }
    }

    private function fulfillmentWarehouseId(int $businessId, mixed $requestedWarehouseId): int
    {
        $warehouseId = $requestedWarehouseId ?: DB::table('warehouses')
            ->where('business_id', $businessId)
            ->where('is_active', true)
            ->orderBy('id')
            ->value('id');
        $warehouseExists = $warehouseId
            && DB::table('warehouses')
                ->where('business_id', $businessId)
                ->where('is_active', true)
                ->where('id', $warehouseId)
                ->exists();

        if (! $warehouseExists) {
            throw new DomainException('Choose an active fulfilment warehouse owned by this business.');
        }

        return (int) $warehouseId;
    }

    private function nextNumber(int $businessId, string $timezone): string
    {
        $year = (int) now($timezone)->year;
        $business = Business::query()->whereKey($businessId)->lockForUpdate()->firstOrFail();
        $business->next_order_number++;
        $business->save();

        return sprintf('SO-%d-%05d', $year, $business->next_order_number);
    }

    private function assertEnums(array $data): void
    {
        if (! PaymentMethod::tryFrom((string) ($data['payment_method'] ?? ''))) {
            throw new DomainException('Choose a valid payment method.');
        }

        if (! OrderSource::tryFrom((string) ($data['order_source'] ?? ''))) {
            throw new DomainException('Choose a valid order source.');
        }
    }

    private function recordStatus(Order $order, ?OrderStatus $from, OrderStatus $to, User $actor, ?string $notes): void
    {
        $order->statusHistories()->create([
            'previous_status' => $from?->value,
            'new_status' => $to->value,
            'changed_by' => $actor->id,
            'notes' => $notes,
            'created_at' => now(),
        ]);
    }
}
