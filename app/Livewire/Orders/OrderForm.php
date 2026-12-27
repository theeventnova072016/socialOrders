<?php

namespace App\Livewire\Orders;

use App\Enums\OrderSource;
use App\Enums\PaymentMethod;
use App\Exceptions\DomainException;
use App\Exceptions\DuplicateCustomerException;
use App\Models\Customer;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Services\OrderService;
use App\Support\CurrentBusiness;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class OrderForm extends Component
{
    public ?Order $order = null;

    public string $customer_id = '';

    public string $customer_name = '';

    public string $customer_phone = '';

    public string $customer_whatsapp = '';

    public string $customer_email = '';

    public string $customer_city = '';

    public string $customer_address = '';

    public string $order_source = 'whatsapp';

    public string $order_date = '';

    public string $discount = '0.00';

    public string $delivery_charges = '0.00';

    public string $payment_method = 'cod';

    public string $fulfillment_warehouse_id = '';

    public string $delivery_address = '';

    public string $notes = '';

    public string $original_customer_message = '';

    public ?int $duplicateCustomerId = null;

    /** @var array<int, array{variant_id: int|string, quantity: int|string, unit_price: string}> */
    public array $items = [];

    public function mount(?Order $order = null): void
    {
        $this->order_date = now()->toDateString();
        $this->order = $order;

        if ($order) {
            Gate::authorize('update', $order);

            if (! $order->itemsAreEditable()) {
                abort(403, 'Only pending orders can be edited here.');
            }

            $this->customer_id = (string) $order->customer_id;
            $this->fulfillment_warehouse_id = (string) ($order->fulfillment_warehouse_id ?? '');
            $this->order_source = $order->order_source;
            $this->order_date = $order->order_date->toDateString();
            $this->discount = (string) $order->discount;
            $this->delivery_charges = (string) $order->delivery_charges;
            $this->payment_method = $order->payment_method;
            $this->delivery_address = $order->delivery_address;
            $this->notes = $order->notes ?? '';
            $this->original_customer_message = $order->original_customer_message ?? '';
            $this->items = $order->items->map(fn ($item) => [
                'variant_id' => $item->product_variant_id,
                'quantity' => $item->quantity,
                'unit_price' => (string) $item->unit_price,
            ])->all();
        } else {
            Gate::authorize('create', Order::class);
            $this->fulfillment_warehouse_id = (string) (DB::table('warehouses')->where('business_id', app(CurrentBusiness::class)->require()->id)->where('is_active', true)->orderBy('id')->value('id') ?? '');
            $this->items = [['variant_id' => '', 'quantity' => 1, 'unit_price' => '']];
            $draft = session()->pull('repeat_order_draft');
            if (is_array($draft) && isset($draft['customer_id'], $draft['items'])) {
                $customer = Customer::query()->find($draft['customer_id']);
                if ($customer) {
                    $this->customer_id = (string) $customer->id;
                    $this->delivery_address = $customer->address;
                    $this->items = [];
                    foreach ($draft['items'] as $line) {
                        $variant = ProductVariant::query()->with('product')->find($line['variant_id'] ?? null);
                        if ($variant && $variant->product?->status === 'active' && $variant->status === 'active') {
                            $this->items[] = ['variant_id' => $variant->id, 'quantity' => max(1, (int) ($line['quantity'] ?? 1)), 'unit_price' => $variant->sellingPrice()];
                        }
                    }
                    if ($this->items === []) {
                        $this->items = [['variant_id' => '', 'quantity' => 1, 'unit_price' => '']];
                    }
                }
            }
        }
    }

    public function updatedCustomerId(): void
    {
        if ($this->customer_id === '') {
            $this->delivery_address = '';

            return;
        }

        $customer = Customer::query()->find($this->customer_id);

        if ($customer) {
            $this->delivery_address = $customer->address;
        }
    }

    public function addItem(): void
    {
        $this->items[] = ['variant_id' => '', 'quantity' => 1, 'unit_price' => ''];
    }

    public function removeItem(int $index): void
    {
        if (count($this->items) > 1) {
            unset($this->items[$index]);
            $this->items = array_values($this->items);
        }
    }

    public function save(OrderService $orders): void
    {
        $businessId = app(CurrentBusiness::class)->require()->id;
        $this->validate([
            'customer_id' => ['nullable', 'integer'],
            'customer_name' => ['required_without:customer_id', 'nullable', 'string', 'max:255'],
            'customer_phone' => ['required_without:customer_id', 'nullable', 'string', 'max:30'],
            'customer_whatsapp' => ['nullable', 'string', 'max:30'],
            'customer_email' => ['nullable', 'email', 'max:255'],
            'customer_city' => ['required_without:customer_id', 'nullable', 'string', 'max:100'],
            'customer_address' => ['required_without:customer_id', 'nullable', 'string', 'max:2000'],
            'order_source' => ['required', Rule::enum(OrderSource::class)],
            'order_date' => ['required', 'date'],
            'discount' => ['required', 'decimal:0,2', 'min:0'],
            'delivery_charges' => ['required', 'decimal:0,2', 'min:0'],
            'payment_method' => ['required', Rule::enum(PaymentMethod::class)],
            'fulfillment_warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')->where('business_id', $businessId)->where('is_active', true)],
            'delivery_address' => ['required', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'original_customer_message' => ['nullable', 'string', 'max:10000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.variant_id' => ['required', 'integer', Rule::exists('product_variants', 'id')->where('business_id', $businessId)],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_price' => ['nullable', 'decimal:0,2', 'min:0'],
        ]);

        $data = [
            'customer_id' => $this->customer_id ?: null,
            'customer_name' => $this->customer_name,
            'customer_phone' => $this->customer_phone,
            'customer_whatsapp' => $this->customer_whatsapp,
            'customer_email' => $this->customer_email,
            'customer_city' => $this->customer_city,
            'customer_address' => $this->customer_address,
            'order_source' => $this->order_source,
            'order_date' => $this->order_date,
            'discount' => $this->discount,
            'delivery_charges' => $this->delivery_charges,
            'payment_method' => $this->payment_method,
            'fulfillment_warehouse_id' => (int) $this->fulfillment_warehouse_id,
            'delivery_address' => $this->delivery_address,
            'notes' => $this->notes,
            'original_customer_message' => $this->original_customer_message,
            'items' => array_map(fn ($item) => [
                'variant_id' => $item['variant_id'],
                'quantity' => $item['quantity'],
                'unit_price' => $item['unit_price'] ?: null,
            ], $this->items),
        ];

        try {
            $order = $this->order
                ? $orders->update($this->order, $data)
                : $orders->create($data, auth()->user());
        } catch (DuplicateCustomerException $exception) {
            $this->duplicateCustomerId = $exception->customer->id;
            $this->addError('customer_phone', $exception->getMessage());

            return;
        } catch (DomainException $exception) {
            $this->addError('items', $exception->getMessage());

            return;
        }

        $this->redirectRoute('orders.show', $order, navigate: true);
    }

    public function render(): View
    {
        return view('livewire.orders.order-form', [
            'customers' => Customer::query()->orderBy('name')->get(['id', 'name', 'phone', 'address']),
            'variants' => ProductVariant::query()->with('product')->where('status', 'active')->whereHas('product', fn ($query) => $query->where('status', 'active'))->orderBy('product_id')->get(),
            'sources' => OrderSource::cases(),
            'paymentMethods' => PaymentMethod::cases(),
            'warehouses' => DB::table('warehouses')->where('business_id', app(CurrentBusiness::class)->require()->id)->where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
