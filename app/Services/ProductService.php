<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\CurrentBusiness;
use App\Support\Money;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ProductService
{
    public function save(array $data, ?Product $product = null, ?UploadedFile $image = null): Product
    {
        return DB::transaction(function () use ($data, $product, $image): Product {
            $businessId = app(CurrentBusiness::class)->require()->id;
            if (! $product) {
                app(PlanEntitlementService::class)->assertCanCreate($businessId, 'product');
            }
            $variants = $this->normalizeVariants($data['variants'] ?? []);

            if ($variants === []) {
                $variants[] = [
                    'id' => null,
                    'sku' => null,
                    'size' => 'Default',
                    'color' => 'Default',
                    'price' => null,
                    'stock_quantity' => 0,
                    'status' => 'active',
                ];
            }

            $payload = [
                'name' => trim($data['name']),
                'sku' => trim($data['sku']),
                'description' => ($data['description'] ?? '') ?: null,
                'category' => ($data['category'] ?? '') ?: null,
                'base_price' => Money::of($data['base_price']),
                'cost_price' => ($data['cost_price'] ?? '') === '' ? null : Money::of($data['cost_price']),
                'status' => $data['status'] ?? 'active',
            ];

            if ($image) {
                if ($product?->image) {
                    Storage::disk('public')->delete($product->image);
                }

                $payload['image'] = $image->store('products/'.$businessId, 'public');
            }

            if ($product) {
                $product->update($payload);
            } else {
                $product = Product::create($payload);
            }

            $this->syncVariants($product, $variants);

            return $product->load('variants');
        });
    }

    public function delete(Product $product): void
    {
        $used = ProductVariant::query()
            ->where('product_id', $product->id)
            ->where(function ($query): void {
                $query->whereHas('orderItems')
                    ->orWhereIn('id', DB::table('stock_movements')->select('product_variant_id'))
                    ->orWhereIn('id', DB::table('stock_transfer_items')->select('product_variant_id'))
                    ->orWhereIn('id', DB::table('warehouse_stocks')->where(fn ($stock) => $stock->where('on_hand', '>', 0)->orWhere('reserved', '>', 0)->orWhere('quarantined', '>', 0))->select('product_variant_id'));
            })
            ->exists();

        if ($used) {
            $product->update(['status' => 'inactive']);
            $product->variants()->update(['status' => 'inactive']);

            return;
        }

        if ($product->image) {
            Storage::disk('public')->delete($product->image);
        }

        $product->delete();
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function normalizeVariants(array $rows): array
    {
        $normalized = [];
        $seen = [];
        $seenSkus = [];

        foreach ($rows as $row) {
            $size = trim((string) ($row['size'] ?? ''));
            $color = trim((string) ($row['color'] ?? ''));

            if ($size === '' && $color === '') {
                continue;
            }

            if ($size === '' || $color === '') {
                throw new DomainException('Each variant needs both a size and a color.');
            }

            $key = strtolower($size.'|'.$color);

            if (isset($seen[$key])) {
                throw new DomainException("The {$size} / {$color} variant is listed more than once.");
            }

            $seen[$key] = true;
            $sku = trim((string) ($row['sku'] ?? '')) ?: null;

            if ($sku !== null) {
                if (isset($seenSkus[strtolower($sku)])) {
                    throw new DomainException("The variant SKU {$sku} is listed more than once.");
                }

                $existingSku = ProductVariant::query()
                    ->where('sku', $sku)
                    ->when(! empty($row['id']), fn ($query) => $query->whereKeyNot($row['id']))
                    ->exists();

                if ($existingSku) {
                    throw new DomainException("The variant SKU {$sku} is already in use in this business.");
                }

                $seenSkus[strtolower($sku)] = true;
            }

            $stock = $row['stock_quantity'] ?? 0;

            if (! preg_match('/^\d+$/', (string) $stock)) {
                throw new DomainException('Stock quantity must be a whole number.');
            }

            if ((int) $stock > 4294967295) {
                throw new DomainException('Stock quantity is larger than the supported maximum.');
            }

            $normalized[] = [
                'id' => $row['id'] ?? null,
                'sku' => $sku,
                'size' => $size,
                'color' => $color,
                'price' => ($row['price'] ?? '') === '' ? null : Money::of($row['price']),
                'stock_quantity' => (int) $stock,
                'status' => ($row['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active',
            ];
        }

        return $normalized;
    }

    /**
     * @param  array<int, array<string, mixed>>  $variants
     */
    private function syncVariants(Product $product, array $variants): void
    {
        $kept = [];

        foreach ($variants as $row) {
            $attributes = [
                'sku' => $row['sku'],
                'size' => $row['size'],
                'color' => $row['color'],
                'price' => $row['price'],
                'stock_quantity' => $row['stock_quantity'],
                'status' => $row['status'],
            ];

            if (! empty($row['id'])) {
                $variant = ProductVariant::query()
                    ->where('product_id', $product->id)
                    ->find($row['id']);

                if (! $variant) {
                    throw new DomainException('A variant on this product could not be found.');
                }

                $previousStock = (int) $variant->stock_quantity;
                $variant->update($attributes);
                $this->syncMainWarehouseStock($variant, $previousStock, (int) $row['stock_quantity'], 'Inventory quantity changed in product editor.');
            } else {
                $variant = $product->variants()->create($attributes);
                $this->syncMainWarehouseStock($variant, 0, (int) $row['stock_quantity'], 'Initial product stock.');
            }

            $kept[] = $variant->id;
        }

        $product->variants()->whereNotIn('id', $kept)->each(function (ProductVariant $variant): void {
            if ($variant->orderItems()->exists()
                || DB::table('stock_movements')->where('product_variant_id', $variant->id)->exists()
                || DB::table('stock_transfer_items')->where('product_variant_id', $variant->id)->exists()
                || DB::table('warehouse_stocks')->where('product_variant_id', $variant->id)->where(fn ($stock) => $stock->where('on_hand', '>', 0)->orWhere('reserved', '>', 0)->orWhere('quarantined', '>', 0))->exists()) {
                $variant->update(['status' => 'inactive']);

                return;
            }

            $variant->delete();
        });
    }

    private function syncMainWarehouseStock(ProductVariant $variant, int $previous, int $current, string $reason): void
    {
        $businessId = (int) $variant->business_id;
        $warehouseId = DB::table('warehouses')->where('business_id', $businessId)->orderBy('id')->value('id');
        if (! $warehouseId) {
            $warehouseId = DB::table('warehouses')->insertGetId(['business_id' => $businessId, 'name' => 'Main warehouse', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
        $balance = DB::table('warehouse_stocks')->where('warehouse_id', $warehouseId)->where('product_variant_id', $variant->id)->lockForUpdate()->first();
        $otherWarehouseOnHand = (int) DB::table('warehouse_stocks')->where('business_id', $businessId)->where('product_variant_id', $variant->id)->where('warehouse_id', '!=', $warehouseId)->sum('on_hand');
        $mainWarehouseStock = $current - $otherWarehouseOnHand;
        if ($mainWarehouseStock < 0) {
            throw new DomainException('Total stock cannot be lower than the stock already held at other warehouses.');
        }
        $difference = $mainWarehouseStock - (int) ($balance->on_hand ?? 0);
        if ($balance) {
            if ($mainWarehouseStock < (int) $balance->reserved + (int) $balance->quarantined) {
                throw new DomainException('Use the warehouse stock adjustment page to change stock held outside the main warehouse.');
            }
            DB::table('warehouse_stocks')->where('id', $balance->id)->update(['on_hand' => $mainWarehouseStock, 'updated_at' => now()]);
        } else {
            DB::table('warehouse_stocks')->insert(['business_id' => $businessId, 'warehouse_id' => $warehouseId, 'product_variant_id' => $variant->id, 'on_hand' => $mainWarehouseStock, 'reserved' => 0, 'quarantined' => 0, 'created_at' => now(), 'updated_at' => now()]);
        }
        if ($difference !== 0) {
            DB::table('stock_movements')->insert([
                'business_id' => $businessId, 'warehouse_id' => $warehouseId, 'product_variant_id' => $variant->id,
                'type' => 'adjustment', 'quantity' => $difference, 'reason' => $reason, 'actor_id' => auth()->id(),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }
}
