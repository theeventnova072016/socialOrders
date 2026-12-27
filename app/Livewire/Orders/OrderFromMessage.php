<?php

namespace App\Livewire\Orders;

use App\Enums\OrderSource;
use App\Enums\PaymentMethod;
use App\Exceptions\DomainException;
use App\Exceptions\DuplicateCustomerException;
use App\Models\Customer;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Services\MessageExtractionService;
use App\Services\OrderService;
use App\Support\CurrentBusiness;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class OrderFromMessage extends Component
{
    public string $message = '';

    public bool $extracted = false;

    public string $extractionProvider = '';

    public array $fieldReview = [];

    public string $customer_id = '';

    public string $customer_name = '';

    public string $customer_phone = '';

    public string $customer_city = '';

    public string $delivery_address = '';

    public string $delivery_charges = '0.00';

    public ?int $duplicateCustomerId = null;

    public string $discount = '0.00';

    /** @var array<int, array{product: string, size: string, color: string, variant_id: int|string, quantity: int|string, confidence: float, match_status: string}> */
    public array $items = [];

    public function mount(): void
    {
        $this->message = (string) session()->pull('phase3_message_draft', '');
    }

    public function extract(MessageExtractionService $extractor): void
    {
        $this->validate(['message' => ['required', 'string', 'max:10000']]);
        $draft = $extractor->extract($this->message);
        $this->extractionProvider = $draft['provider'];
        $this->fieldReview = $draft['fields'];
        $this->customer_id = (string) ($draft['customer_id'] ?? '');
        $this->customer_name = $draft['name'] ?? '';
        $this->customer_phone = $draft['phone'] ?? '';
        $this->delivery_address = $draft['address'] ?? '';
        $this->customer_city = $draft['city'] ?? '';
        $this->items = array_map(fn ($item) => [
            'product' => $item['product'],
            'size' => $item['size'] ?? '',
            'color' => $item['color'] ?? '',
            'variant_id' => $item['matched_variant_id'] ?? '',
            'quantity' => $item['quantity'],
            'confidence' => $item['confidence'],
            'match_status' => $item['status'],
        ], $draft['items']);
        $this->extracted = true;
    }

    public function addItem(): void
    {
        $this->items[] = ['product' => '', 'size' => '', 'color' => '', 'variant_id' => '', 'quantity' => 1, 'confidence' => 0.0, 'match_status' => 'needs_review'];
    }

    public function updatedCustomerId(): void
    {
        if ($this->customer_id === '') {
            return;
        }

        $customer = Customer::query()->find($this->customer_id);

        if ($customer) {
            $this->customer_name = $customer->name;
            $this->customer_phone = $customer->phone;
            $this->customer_city = $customer->city;
            $this->delivery_address = $customer->address;
        }
    }

    public function removeItem(int $index): void
    {
        unset($this->items[$index]);
        $this->items = array_values($this->items);
    }

    public function save(OrderService $orders): void
    {
        abort_unless($this->extracted, 403);
        Gate::authorize('create', Order::class);
        $businessId = app(CurrentBusiness::class)->require()->id;
        $this->validate([
            'customer_id' => ['nullable', 'integer'],
            'customer_name' => ['required_without:customer_id', 'nullable', 'string', 'max:255'],
            'customer_phone' => ['required_without:customer_id', 'nullable', 'string', 'max:30'],
            'customer_city' => ['required_without:customer_id', 'nullable', 'string', 'max:100'],
            'delivery_address' => ['required', 'string', 'max:2000'],
            'discount' => ['required', 'decimal:0,2', 'min:0'],
            'delivery_charges' => ['required', 'decimal:0,2', 'min:0'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.variant_id' => ['required', 'integer', Rule::exists('product_variants', 'id')->where('business_id', $businessId)],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
        ]);

        try {
            $order = $orders->create([
                'customer_id' => $this->customer_id ?: null,
                'customer_name' => $this->customer_name,
                'customer_phone' => $this->customer_phone,
                'customer_city' => $this->customer_city,
                'customer_address' => $this->delivery_address,
                'order_source' => OrderSource::WhatsApp->value,
                'order_date' => now()->toDateString(),
                'discount' => $this->discount,
                'delivery_charges' => $this->delivery_charges,
                'payment_method' => PaymentMethod::Cod->value,
                'delivery_address' => $this->delivery_address,
                'original_customer_message' => $this->message,
                'items' => array_map(fn ($item) => [
                    'variant_id' => $item['variant_id'],
                    'quantity' => $item['quantity'],
                ], $this->items),
            ], auth()->user());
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
        return view('livewire.orders.order-from-message', [
            'customers' => Customer::query()->orderBy('name')->get(['id', 'name', 'phone', 'address']),
            'variants' => ProductVariant::query()->with('product')->where('status', 'active')->whereHas('product', fn ($query) => $query->where('status', 'active'))->orderBy('product_id')->get(),
        ]);
    }
}
