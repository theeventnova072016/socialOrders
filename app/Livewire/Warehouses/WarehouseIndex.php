<?php

namespace App\Livewire\Warehouses;

use App\Exceptions\DomainException;
use App\Models\ProductVariant;
use App\Services\WarehouseService;
use App\Support\BusinessPermissions;
use App\Support\CurrentBusiness;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class WarehouseIndex extends Component
{
    public string $name = '';

    public string $address = '';

    public string $contact = '';

    public string $adjustWarehouseId = '';

    public string $adjustVariantId = '';

    public string $adjustment = '';

    public string $adjustmentReason = '';

    public string $sourceWarehouseId = '';

    public string $destinationWarehouseId = '';

    public string $transferVariantId = '';

    public string $transferQuantity = '1';

    public string $transferReason = '';

    public string $transferReference = '';

    public string $transferKey = '';

    public function mount(): void
    {
        abort_unless(app(BusinessPermissions::class)->allows(auth()->user(), 'inventory.view'), 403);
        $this->transferKey = (string) Str::uuid();
    }

    public function createWarehouse(WarehouseService $warehouses): void
    {
        abort_unless(app(BusinessPermissions::class)->allows(auth()->user(), 'inventory.manage'), 403);
        $businessId = app(CurrentBusiness::class)->require()->id;
        $data = $this->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('warehouses', 'name')->where('business_id', $businessId)],
            'address' => ['nullable', 'string', 'max:2000'],
            'contact' => ['nullable', 'string', 'max:255'],
        ]);

        $warehouses->create($data, auth()->user());
        $this->reset('name', 'address', 'contact');
        session()->flash('status', 'Warehouse created.');
    }

    public function setActive(int $warehouseId, bool $active, WarehouseService $warehouses): void
    {
        try {
            $warehouses->setActive($warehouseId, $active, auth()->user());
            session()->flash('status', $active ? 'Warehouse activated.' : 'Warehouse deactivated.');
        } catch (DomainException $exception) {
            $this->addError('warehouse', $exception->getMessage());
        }
    }

    public function adjustStock(WarehouseService $warehouses): void
    {
        abort_unless(app(BusinessPermissions::class)->allows(auth()->user(), 'inventory.manage'), 403);
        $businessId = app(CurrentBusiness::class)->require()->id;
        $data = $this->validate([
            'adjustWarehouseId' => ['required', 'integer', Rule::exists('warehouses', 'id')->where('business_id', $businessId)->where('is_active', true)],
            'adjustVariantId' => ['required', 'integer', Rule::exists('product_variants', 'id')->where('business_id', $businessId)],
            'adjustment' => ['required', 'integer', 'min:-4294967295', 'max:4294967295', 'not_in:0'],
            'adjustmentReason' => ['required', 'string', 'max:2000'],
        ]);

        try {
            $warehouses->adjust((int) $data['adjustWarehouseId'], (int) $data['adjustVariantId'], (int) $data['adjustment'], $data['adjustmentReason'], auth()->user());
            $this->reset('adjustVariantId', 'adjustment', 'adjustmentReason');
            session()->flash('status', 'Stock adjustment recorded in the movement ledger.');
        } catch (DomainException $exception) {
            $this->addError('adjustment', $exception->getMessage());
        }
    }

    public function createTransfer(WarehouseService $warehouses): void
    {
        abort_unless(app(BusinessPermissions::class)->allows(auth()->user(), 'inventory.manage'), 403);
        $businessId = app(CurrentBusiness::class)->require()->id;
        $data = $this->validate([
            'sourceWarehouseId' => ['required', 'integer', Rule::exists('warehouses', 'id')->where('business_id', $businessId)->where('is_active', true)],
            'destinationWarehouseId' => ['required', 'integer', 'different:sourceWarehouseId', Rule::exists('warehouses', 'id')->where('business_id', $businessId)->where('is_active', true)],
            'transferVariantId' => ['required', 'integer', Rule::exists('product_variants', 'id')->where('business_id', $businessId)],
            'transferQuantity' => ['required', 'integer', 'min:1', 'max:4294967295'],
            'transferReason' => ['required', 'string', 'max:2000'],
            'transferReference' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $warehouses->createTransfer((int) $data['sourceWarehouseId'], (int) $data['destinationWarehouseId'], [[
                'variant_id' => (int) $data['transferVariantId'], 'quantity' => (int) $data['transferQuantity'],
            ]], $data['transferReason'], $data['transferReference'] ?: null, auth()->user(), $this->transferKey);
            $this->reset('transferVariantId', 'transferQuantity', 'transferReason', 'transferReference');
            $this->transferQuantity = '1';
            $this->transferKey = (string) Str::uuid();
            session()->flash('status', 'Transfer draft created. Stock moves only when it is dispatched.');
        } catch (DomainException $exception) {
            $this->addError('transferVariantId', $exception->getMessage());
        }
    }

    public function dispatchTransfer(int $transferId, WarehouseService $warehouses): void
    {
        try {
            $warehouses->dispatch($transferId, auth()->user());
            session()->flash('status', 'Transfer dispatched; source stock was deducted.');
        } catch (DomainException $exception) {
            $this->addError('transfer', $exception->getMessage());
        }
    }

    public function receiveTransfer(int $transferId, WarehouseService $warehouses): void
    {
        try {
            $warehouses->receive($transferId, auth()->user());
            session()->flash('status', 'Transfer received; destination stock was added once.');
        } catch (DomainException $exception) {
            $this->addError('transfer', $exception->getMessage());
        }
    }

    public function cancelTransfer(int $transferId, WarehouseService $warehouses): void
    {
        try {
            $warehouses->cancelDraft($transferId, auth()->user());
            session()->flash('status', 'Draft transfer cancelled.');
        } catch (DomainException $exception) {
            $this->addError('transfer', $exception->getMessage());
        }
    }

    public function render(): View
    {
        $businessId = app(CurrentBusiness::class)->require()->id;
        $warehouses = DB::table('warehouses')->where('business_id', $businessId)->orderBy('name')->get();
        $stocks = DB::table('warehouse_stocks as stock')
            ->join('warehouses', 'warehouses.id', '=', 'stock.warehouse_id')
            ->join('product_variants', 'product_variants.id', '=', 'stock.product_variant_id')
            ->join('products', 'products.id', '=', 'product_variants.product_id')
            ->where('stock.business_id', $businessId)
            ->orderBy('warehouses.name')->orderBy('products.name')
            ->get(['warehouses.name as warehouse_name', 'products.name as product_name', 'product_variants.id as variant_id', 'product_variants.sku', 'product_variants.size', 'product_variants.color', 'stock.on_hand', 'stock.reserved', 'stock.quarantined']);
        $transfers = DB::table('stock_transfers as transfer')
            ->join('warehouses as source', 'source.id', '=', 'transfer.source_warehouse_id')
            ->join('warehouses as destination', 'destination.id', '=', 'transfer.destination_warehouse_id')
            ->where('transfer.business_id', $businessId)
            ->orderByDesc('transfer.id')->limit(30)
            ->get(['transfer.id', 'transfer.status', 'transfer.reason', 'transfer.reference', 'transfer.created_at', 'source.name as source_name', 'destination.name as destination_name']);
        foreach ($transfers as $transfer) {
            $transfer->items = DB::table('stock_transfer_items as item')
                ->join('product_variants', 'product_variants.id', '=', 'item.product_variant_id')
                ->join('products', 'products.id', '=', 'product_variants.product_id')
                ->where('item.stock_transfer_id', $transfer->id)
                ->get(['products.name as product_name', 'product_variants.size', 'product_variants.color', 'item.quantity']);
        }

        return view('livewire.warehouses.warehouse-index', [
            'warehouses' => $warehouses,
            'stocks' => $stocks,
            'transfers' => $transfers,
            'variants' => ProductVariant::query()->with('product')->where('status', 'active')->whereHas('product', fn ($query) => $query->where('status', 'active'))->orderBy('product_id')->get(),
            'canManage' => app(BusinessPermissions::class)->allows(auth()->user(), 'inventory.manage'),
        ]);
    }
}
