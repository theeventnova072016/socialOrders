<?php

namespace App\Livewire\Orders;

use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Queries\OrderFilter;
use App\Support\BusinessPermissions;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class OrderIndex extends Component
{
    use WithPagination;

    public string $search = '';

    public string $orderStatus = '';

    public string $paymentStatus = '';

    public string $source = '';

    public string $from = '';

    public string $to = '';

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'orderStatus', 'paymentStatus', 'source', 'from', 'to'], true)) {
            $this->resetPage();
        }
    }

    public function render(): View
    {
        $this->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'orderStatus' => ['nullable', 'in:'.implode(',', array_column(OrderStatus::cases(), 'value'))],
            'paymentStatus' => ['nullable', 'in:'.implode(',', array_column(PaymentStatus::cases(), 'value'))],
            'source' => ['nullable', 'in:'.implode(',', array_column(OrderSource::cases(), 'value'))],
        ]);

        $filter = new OrderFilter(
            $this->search ?: null,
            $this->orderStatus ?: null,
            $this->paymentStatus ?: null,
            $this->source ?: null,
            $this->from ?: null,
            $this->to ?: null,
        );
        $orders = $filter->apply(Order::query()->with('customer'))->paginate(15);

        return view('livewire.orders.order-index', [
            'orders' => $orders,
            'statuses' => OrderStatus::cases(),
            'paymentStatuses' => PaymentStatus::cases(),
            'sources' => OrderSource::cases(),
            'canViewFinancial' => app(BusinessPermissions::class)->allows(auth()->user(), 'payments.view'),
        ]);
    }
}
