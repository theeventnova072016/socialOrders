<?php

namespace App\Livewire\Settlements;

use App\Exceptions\DomainException;
use App\Services\CodSettlementService;
use App\Support\CurrentBusiness;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class SettlementsIndex extends Component
{
    public string $courierFilter = '';

    public string $statusFilter = '';

    public string $fromDate = '';

    public string $toDate = '';

    public ?int $selectedShipment = null;

    public string $collectedAmount = '0.00';

    public string $transferredAmount = '0.00';

    public string $deductions = '0.00';

    public string $adjustments = '0.00';

    public string $status = 'pending';

    public string $reference = '';

    public string $paymentDate = '';

    public string $notes = '';

    public string $idempotencyKey = '';

    public function mount(): void
    {
        $this->assertOwner();
        $this->paymentDate = now()->toDateString();
    }

    public function openEntry(int $shipmentId): void
    {
        $this->assertOwner();
        $shipment = DB::table('shipments')->where('business_id', app(CurrentBusiness::class)->require()->id)->where('id', $shipmentId)->firstOrFail();
        $this->selectedShipment = $shipmentId;
        $this->idempotencyKey = (string) Str::uuid();
        $this->collectedAmount = (string) $shipment->expected_cod;
        $this->transferredAmount = (string) $shipment->expected_cod;
        $this->deductions = '0.00';
        $this->adjustments = '0.00';
        $this->status = 'settled';
        $this->paymentDate = now()->toDateString();
        $this->resetErrorBag();
    }

    public function save(CodSettlementService $settlements): void
    {
        $this->assertOwner();
        $this->validate([
            'selectedShipment' => ['required', 'integer'],
            'collectedAmount' => ['required', 'decimal:0,2', 'min:0'],
            'transferredAmount' => ['required', 'decimal:0,2', 'min:0'],
            'deductions' => ['required', 'decimal:0,2', 'min:0'],
            'adjustments' => ['required', 'decimal:0,2', 'min:0'],
            'status' => ['required', 'in:pending,partially_settled,settled,disputed'],
            'reference' => ['nullable', 'string', 'max:255'],
            'paymentDate' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        try {
            $settlements->record($this->selectedShipment, [
                'collected_amount' => $this->collectedAmount, 'transferred_amount' => $this->transferredAmount,
                'deductions' => $this->deductions, 'adjustments' => $this->adjustments, 'status' => $this->status,
                'idempotency_key' => $this->idempotencyKey, 'reference' => $this->reference ?: null, 'payment_date' => $this->paymentDate ?: null, 'notes' => $this->notes ?: null,
            ], auth()->id());
            $this->selectedShipment = null;
            session()->flash('status', 'Courier settlement entry saved separately from order payments.');
        } catch (DomainException $exception) {
            $this->addError('transferredAmount', $exception->getMessage());
        }
    }

    public function render(): View
    {
        $businessId = app(CurrentBusiness::class)->require()->id;
        $shipments = DB::table('shipments as s')->join('orders as o', 'o.id', '=', 's.order_id')->join('customers as c', 'c.id', '=', 'o.customer_id')
            ->where('s.business_id', $businessId)->when($this->courierFilter !== '', fn ($q) => $q->where('s.courier', $this->courierFilter))
            ->when($this->fromDate !== '', fn ($q) => $q->whereDate('s.created_at', '>=', $this->fromDate))->when($this->toDate !== '', fn ($q) => $q->whereDate('s.created_at', '<=', $this->toDate))
            ->select('s.*', 'o.order_number', 'c.name as customer_name')->orderByDesc('s.id')->get();
        $entries = DB::table('cod_settlements as cs')->join('shipments as s', 's.id', '=', 'cs.shipment_id')->join('orders as o', 'o.id', '=', 's.order_id')
            ->where('cs.business_id', $businessId)->when($this->courierFilter !== '', fn ($q) => $q->where('s.courier', $this->courierFilter))
            ->when($this->statusFilter !== '', fn ($q) => $q->where('cs.status', $this->statusFilter))
            ->when($this->fromDate !== '', fn ($q) => $q->whereDate('cs.payment_date', '>=', $this->fromDate))->when($this->toDate !== '', fn ($q) => $q->whereDate('cs.payment_date', '<=', $this->toDate))
            ->select('cs.*', 's.courier', 's.expected_cod', 'o.order_number')->orderByDesc('cs.id')->get();

        return view('livewire.settlements.settlements-index', ['shipments' => $shipments, 'entries' => $entries, 'couriers' => DB::table('shipments')->where('business_id', $businessId)->distinct()->orderBy('courier')->pluck('courier')]);
    }

    private function assertOwner(): void
    {
        abort_unless((int) app(CurrentBusiness::class)->require()->owner_id === (int) auth()->id(), 403);
    }
}
