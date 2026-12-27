<?php

namespace App\Livewire\Customers;

use App\Models\Customer;
use App\Support\BusinessPermissions;
use App\Support\Money;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class CustomerShow extends Component
{
    public Customer $customer;

    public function mount(Customer $customer): void
    {
        Gate::authorize('view', $customer);
        $this->customer = $customer;
    }

    public function repeatOrder(int $orderId): mixed
    {
        $order = $this->customer->orders()->with('items')->findOrFail($orderId);
        Gate::authorize('view', $order);
        session()->put('repeat_order_draft', [
            'customer_id' => $this->customer->id,
            'items' => $order->items->map(fn ($item) => ['variant_id' => $item->product_variant_id, 'quantity' => $item->quantity])->all(),
        ]);

        return $this->redirectRoute('orders.create', navigate: true);
    }

    public function render(): View
    {
        $orders = $this->customer->orders()->with('items')->latest('order_date')->latest('id')->paginate(10);
        $purchaseTotal = '0.00';

        foreach ($this->customer->orders()->whereIn('order_status', config('socialorder.sales_statuses'))->pluck('total') as $amount) {
            $purchaseTotal = Money::add($purchaseTotal, (string) $amount);
        }

        return view('livewire.customers.customer-show', [
            'orders' => $orders,
            'totalOrders' => $this->customer->orders()->count(),
            'purchaseTotal' => $purchaseTotal,
            'lastOrderDate' => $this->customer->orders()->max('order_date'),
            'canViewFinancial' => app(BusinessPermissions::class)->allows(auth()->user(), 'payments.view'),
        ]);
    }
}
