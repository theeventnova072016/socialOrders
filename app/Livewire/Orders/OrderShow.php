<?php

namespace App\Livewire\Orders;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Exceptions\DomainException;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Services\OrderService;
use App\Services\PaymentService;
use App\Services\ReturnFinancialService;
use App\Services\ReturnService;
use App\Services\ShipmentService;
use App\Support\BusinessPermissions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class OrderShow extends Component
{
    public Order $order;

    public string $nextStatus = '';

    public string $statusNote = '';

    public string $paymentAmount = '';

    public string $paymentMethod = 'cash';

    public string $paymentStatus = 'successful';

    public string $paymentReference = '';

    public string $paymentDate = '';

    public string $paymentNotes = '';

    public string $shipmentCourier = '';

    public string $shipmentTracking = '';

    public string $shipmentUrl = '';

    public string $shipmentReference = '';

    public string $returnReason = '';

    public string $returnType = 'return';

    public array $returnLines = [];

    public array $inspectionDecisions = [];

    public ?int $financialReturnId = null;

    public string $financialType = 'refund';

    public string $financialAmount = '';

    public string $financialReference = '';

    public string $financialDate = '';

    public string $financialNotes = '';

    public string $returnRequestKey = '';

    public string $settlementRequestKey = '';

    public function mount(Order $order): void
    {
        Gate::authorize('view', $order);
        $this->order = $order->load(['customer', 'items', 'payments', 'statusHistories.actor']);
        $this->paymentDate = now()->toDateString();
        $this->financialDate = now()->toDateString();
        $this->returnRequestKey = (string) Str::uuid();
        $this->returnLines = $this->order->items->map(fn ($item) => ['order_item_id' => $item->id, 'quantity' => 0, 'replacement_variant_id' => null])->all();
    }

    public function transition(OrderService $orders): void
    {
        Gate::authorize('update', $this->order);
        $this->validate([
            'nextStatus' => ['required', Rule::enum(OrderStatus::class)],
            'statusNote' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $this->order = $orders->transition($this->order, OrderStatus::from($this->nextStatus), auth()->user(), $this->statusNote)->load(['customer', 'items', 'payments', 'statusHistories.actor']);
            $this->nextStatus = '';
            $this->statusNote = '';
            session()->flash('status', 'Order status updated.');
        } catch (DomainException $exception) {
            $this->addError('nextStatus', $exception->getMessage());
        }
    }

    public function recordPayment(PaymentService $payments): void
    {
        Gate::authorize('update', $this->order);
        abort_unless(app(BusinessPermissions::class)->allows(auth()->user(), 'payments.record'), 403);
        $this->validate([
            'paymentAmount' => ['required', 'decimal:0,2', 'gt:0'],
            'paymentMethod' => ['required', Rule::enum(PaymentMethod::class)],
            'paymentStatus' => ['required', 'in:successful,refunded'],
            'paymentReference' => ['nullable', 'string', 'max:255'],
            'paymentDate' => ['required', 'date'],
            'paymentNotes' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $payments->record($this->order, [
                'amount' => $this->paymentAmount,
                'payment_method' => $this->paymentMethod,
                'status' => $this->paymentStatus,
                'payment_reference' => $this->paymentReference,
                'payment_date' => $this->paymentDate,
                'notes' => $this->paymentNotes,
            ]);
            $this->order->refresh()->load(['customer', 'items', 'payments', 'statusHistories.actor']);
            $this->paymentAmount = '';
            $this->paymentReference = '';
            $this->paymentNotes = '';
            $this->paymentStatus = 'successful';
            session()->flash('status', 'Payment recorded.');
        } catch (DomainException $exception) {
            $this->addError('paymentAmount', $exception->getMessage());
        }
    }

    public function recordManualShipment(ShipmentService $shipments): void
    {
        Gate::authorize('update', $this->order);
        abort_unless(app(BusinessPermissions::class)->allows(auth()->user(), 'shipments.create'), 403);
        $this->validate([
            'shipmentCourier' => ['required', 'string', 'max:100'],
            'shipmentTracking' => ['nullable', 'string', 'max:120'],
            'shipmentUrl' => ['nullable', 'url', 'max:1000'],
            'shipmentReference' => ['nullable', 'string', 'max:120'],
        ]);
        try {
            $shipments->recordManual($this->order, $this->shipmentCourier, $this->shipmentTracking ?: null, $this->shipmentUrl ?: null, $this->shipmentReference ?: null, (string) auth()->id());
            $this->reset('shipmentCourier', 'shipmentTracking', 'shipmentUrl', 'shipmentReference');
            session()->flash('status', 'Manual shipment record saved. No courier API booking was made.');
        } catch (DomainException $exception) {
            $this->addError('shipmentCourier', $exception->getMessage());
        }
    }

    public function updateShipmentStatus(int $shipmentId, string $status, ShipmentService $shipments): void
    {
        Gate::authorize('update', $this->order);
        abort_unless(app(BusinessPermissions::class)->allows(auth()->user(), 'shipments.update'), 403);
        abort_unless(DB::table('shipments')->where('id', $shipmentId)->where('business_id', $this->order->business_id)->where('order_id', $this->order->id)->exists(), 404);
        try {
            $shipments->updateManualStatus($shipmentId, $status, null, auth()->id());
            session()->flash('status', 'Manual shipment status and history updated. Order status was not changed.');
        } catch (DomainException $exception) {
            $this->addError('shipmentCourier', $exception->getMessage());
        }
    }

    public function createReturn(ReturnService $returns): void
    {
        Gate::authorize('update', $this->order);
        abort_unless(app(BusinessPermissions::class)->allows(auth()->user(), 'returns.create'), 403);
        $this->validate([
            'returnType' => ['required', 'in:return,exchange'],
            'returnReason' => ['required', 'string', 'max:2000'],
            'returnLines' => ['required', 'array', 'min:1'],
            'returnLines.*.order_item_id' => ['required', 'integer'],
            'returnLines.*.quantity' => ['required', 'integer', 'min:0'],
            'returnLines.*.replacement_variant_id' => ['nullable', 'integer'],
        ]);
        $items = array_values(array_filter($this->returnLines, fn ($line) => (int) $line['quantity'] > 0));
        try {
            $returns->create($this->order, $items, $this->returnReason, auth()->id(), $this->returnType, $this->returnRequestKey);
            $this->returnReason = '';
            $this->returnRequestKey = (string) Str::uuid();
            $this->returnLines = collect($this->returnLines)->map(fn ($line) => [...$line, 'quantity' => 0])->all();
            session()->flash('status', 'Return/exchange request created.');
        } catch (DomainException $exception) {
            $this->addError('returnReason', $exception->getMessage());
        }
    }

    public function decideReturn(int $returnId, string $decision): void
    {
        Gate::authorize('update', $this->order);
        abort_unless(app(BusinessPermissions::class)->allows(auth()->user(), 'returns.update'), 403);
        abort_unless(in_array($decision, ['approved', 'rejected'], true), 422);
        $request = DB::table('return_requests')->where('id', $returnId)->where('business_id', $this->order->business_id)->where('order_id', $this->order->id)->where('status', 'requested')->first();
        abort_unless($request, 404);
        DB::table('return_requests')->where('id', $returnId)->update(['status' => $decision, 'updated_at' => now()]);
        DB::table('business_activity_logs')->insert(['business_id' => $this->order->business_id, 'user_id' => auth()->id(), 'action' => 'return.'.$decision, 'subject_type' => 'return_request', 'subject_id' => $returnId, 'created_at' => now()]);
    }

    public function inspectReturn(int $returnId, ReturnService $returns): void
    {
        Gate::authorize('update', $this->order);
        abort_unless(app(BusinessPermissions::class)->allows(auth()->user(), 'returns.update'), 403);
        $rows = DB::table('return_items')->where('return_request_id', $returnId)->pluck('id');
        $inspection = [];
        foreach ($rows as $id) {
            $decision = $this->inspectionDecisions[$id] ?? ['status' => 'damaged', 'restock' => false, 'reason' => 'Not marked resalable'];
            $inspection[$id] = ['status' => $decision['status'] ?? 'damaged', 'restock' => (bool) ($decision['restock'] ?? false), 'reason' => (string) ($decision['reason'] ?? '')];
        }
        try {
            $returns->receiveAndInspect($returnId, $inspection, auth()->id());
            session()->flash('status', 'Return received and inspection recorded. Eligible items were restocked once.');
        } catch (DomainException $exception) {
            $this->addError('returnReason', $exception->getMessage());
        }
    }

    public function openReturnFinance(int $returnId, string $type): void
    {
        abort_unless(app(BusinessPermissions::class)->allows(auth()->user(), 'payments.record'), 403);
        abort_unless(in_array($type, ['refund', 'additional_payment'], true), 422);
        abort_unless(DB::table('return_requests')->where('id', $returnId)->where('business_id', $this->order->business_id)->where('order_id', $this->order->id)->exists(), 404);
        $this->financialReturnId = $returnId;
        $this->financialType = $type;
    }

    public function recordReturnFinancial(ReturnFinancialService $financial): void
    {
        abort_unless(app(BusinessPermissions::class)->allows(auth()->user(), 'payments.record'), 403);
        $this->validate([
            'financialReturnId' => ['required', 'integer'], 'financialType' => ['required', 'in:refund,additional_payment'],
            'financialAmount' => ['required', 'decimal:0,2', 'gt:0'], 'financialReference' => ['nullable', 'string', 'max:255'],
            'financialDate' => ['nullable', 'date'], 'financialNotes' => ['nullable', 'string', 'max:2000'],
        ]);
        try {
            $financial->record($this->financialReturnId, $this->financialType, $this->financialAmount, ['reference' => $this->financialReference ?: null, 'payment_date' => $this->financialDate ?: null, 'notes' => $this->financialNotes ?: null], auth()->id());
            $this->reset('financialReturnId', 'financialAmount', 'financialReference', 'financialNotes');
            session()->flash('status', 'Financial entry recorded as pending; no original order payment was changed.');
        } catch (DomainException $exception) {
            $this->addError('financialAmount', $exception->getMessage());
        }
    }

    public function markReturnFinancialPaid(int $entryId, ReturnFinancialService $financial): void
    {
        abort_unless(app(BusinessPermissions::class)->allows(auth()->user(), 'payments.record'), 403);
        abort_unless(DB::table('return_financial_entries as f')->join('return_requests as r', 'r.id', '=', 'f.return_request_id')->where('f.id', $entryId)->where('f.business_id', $this->order->business_id)->where('r.order_id', $this->order->id)->exists(), 404);
        $financial->markPaid($entryId, auth()->id());
        session()->flash('status', 'Return financial entry marked paid.');
    }

    public function completeReturn(int $returnId, ReturnService $returns): void
    {
        Gate::authorize('update', $this->order);
        abort_unless(app(BusinessPermissions::class)->allows(auth()->user(), 'returns.update'), 403);
        abort_unless(DB::table('return_requests')->where('id', $returnId)->where('business_id', $this->order->business_id)->where('order_id', $this->order->id)->exists(), 404);
        try {
            $returns->complete($returnId, auth()->id());
            session()->flash('status', 'Return/exchange marked completed.');
        } catch (DomainException $exception) {
            $this->addError('returnReason', $exception->getMessage());
        }
    }

    public function saveNote(OrderService $orders): void
    {
        Gate::authorize('update', $this->order);
        $this->validate(['order.notes' => ['nullable', 'string', 'max:5000']]);
        $this->order = $orders->addNote($this->order, $this->order->notes)->load(['customer', 'items', 'payments', 'statusHistories.actor']);
        session()->flash('status', 'Internal note saved.');
    }

    public function render(): View
    {
        return view('livewire.orders.order-show', [
            'allowedTransitions' => $this->order->order_status->allowed(),
            'canViewFinancial' => app(BusinessPermissions::class)->allows(auth()->user(), 'payments.view'),
            'fulfillmentWarehouseName' => $this->order->fulfillment_warehouse_id
                ? DB::table('warehouses')->where('business_id', $this->order->business_id)->where('id', $this->order->fulfillment_warehouse_id)->value('name')
                : null,
            'paymentMethods' => PaymentMethod::cases(),
            'shipments' => DB::table('shipments')->where('business_id', $this->order->business_id)->where('order_id', $this->order->id)->orderByDesc('id')->get(),
            'shipmentEvents' => DB::table('shipment_events')->where('business_id', $this->order->business_id)->whereIn('shipment_id', DB::table('shipments')->where('business_id', $this->order->business_id)->where('order_id', $this->order->id)->select('id'))->orderByDesc('occurred_at')->get()->groupBy('shipment_id'),
            'variants' => ProductVariant::query()->with('product')->where('status', 'active')->orderBy('product_id')->orderBy('size')->orderBy('color')->get(),
            'returnRequests' => DB::table('return_requests')->where('business_id', $this->order->business_id)->where('order_id', $this->order->id)->orderByDesc('id')->get(),
            'returnItems' => DB::table('return_items')->where('business_id', $this->order->business_id)->whereIn('return_request_id', DB::table('return_requests')->where('business_id', $this->order->business_id)->where('order_id', $this->order->id)->select('id'))->get()->groupBy('return_request_id'),
            'returnFinancialEntries' => DB::table('return_financial_entries')->where('business_id', $this->order->business_id)->whereIn('return_request_id', DB::table('return_requests')->where('business_id', $this->order->business_id)->where('order_id', $this->order->id)->select('id'))->orderByDesc('id')->get()->groupBy('return_request_id'),
        ]);
    }
}
