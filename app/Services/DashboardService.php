<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Support\CurrentBusiness;
use App\Support\Money;
use Carbon\Carbon;
use Carbon\CarbonPeriod;

class DashboardService
{
    /**
     * @return array<string, mixed>
     */
    public function metrics(?string $from, ?string $to): array
    {
        $business = app(CurrentBusiness::class)->get();

        if ($business === null) {
            $today = now('Asia/Karachi')->toDateString();

            return $this->empty($from ?: $today, $to ?: $today);
        }

        $timezone = $business->timezone ?: 'Asia/Karachi';
        $today = now($timezone)->toDateString();
        $from = $from ?: $today;
        $to = $to ?: $today;
        $currency = $business->currency ?? 'PKR';

        $orders = Order::query()
            ->whereDate('order_date', '>=', $from)
            ->whereDate('order_date', '<=', $to);

        $salesOrders = (clone $orders)->whereIn('order_status', config('socialorder.sales_statuses'));
        $sales = $this->sumColumn((clone $salesOrders), 'total');
        $paid = Money::sub(
            $this->sumPayments('successful', $from, $to),
            $this->sumPayments('refunded', $from, $to),
        );

        if (str_starts_with($paid, '-')) {
            $paid = '0.00';
        }

        $outstanding = '0.00';

        foreach ((clone $salesOrders)->get(['total', 'amount_paid']) as $order) {
            $outstanding = Money::add(
                $outstanding,
                $this->nonNegative(Money::sub((string) $order->total, (string) $order->amount_paid)),
            );
        }

        return [
            'from' => $from,
            'to' => $to,
            'currency' => $currency,
            'orders' => (clone $orders)->count(),
            'sales' => $sales,
            'paid' => $paid,
            'outstanding' => $outstanding,
            'pending' => (clone $orders)->where('order_status', 'pending')->count(),
            'confirmed' => (clone $orders)->where('order_status', 'confirmed')->count(),
            'delivered' => (clone $orders)->where('order_status', 'delivered')->count(),
            'cancelled' => (clone $orders)->where('order_status', 'cancelled')->count(),
            'recent' => Order::query()->with('customer')->latest('id')->limit(8)->get(),
            'top_products' => $this->topProducts($from, $to),
            'trend' => $this->orderTrend($timezone),
            'status_mix' => $this->statusMix(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function empty(string $from, string $to): array
    {
        $today = now('Asia/Karachi')->startOfDay();
        $trend = collect(range(6, 0))->map(function (int $days) use ($today): array {
            $day = $today->copy()->subDays($days);

            return ['date' => $day->toDateString(), 'label' => $day->format('D'), 'count' => 0];
        })->all();

        return [
            'from' => $from,
            'to' => $to,
            'currency' => 'PKR',
            'orders' => 0,
            'sales' => '0.00',
            'paid' => '0.00',
            'outstanding' => '0.00',
            'pending' => 0,
            'confirmed' => 0,
            'delivered' => 0,
            'cancelled' => 0,
            'recent' => collect(),
            'top_products' => [],
            'trend' => $trend,
            'status_mix' => [
                ['label' => 'Pending', 'count' => 0, 'color' => '#f59e0b'],
                ['label' => 'In progress', 'count' => 0, 'color' => '#4f46e5'],
                ['label' => 'Delivered', 'count' => 0, 'color' => '#10b981'],
                ['label' => 'Closed', 'count' => 0, 'color' => '#94a3b8'],
            ],
        ];
    }

    /**
     * @return array<int, array{date: string, label: string, count: int}>
     */
    private function orderTrend(string $timezone): array
    {
        $end = now($timezone)->startOfDay();
        $start = $end->copy()->subDays(6);
        $counts = [];
        foreach (CarbonPeriod::create($start, $end) as $day) {
            $counts[$day->toDateString()] = 0;
        }
        foreach (Order::query()->whereDate('order_date', '>=', $start->toDateString())->whereDate('order_date', '<=', $end->toDateString())->get(['order_date']) as $order) {
            $date = $order->order_date->toDateString();
            if (array_key_exists($date, $counts)) {
                $counts[$date]++;
            }
        }

        return collect($counts)->map(fn (int $count, string $date): array => [
            'date' => $date,
            'label' => Carbon::parse($date, $timezone)->format('D'),
            'count' => $count,
        ])->values()->all();
    }

    /**
     * @return array<int, array{label: string, count: int, color: string}>
     */
    private function statusMix(): array
    {
        $counts = Order::query()->selectRaw('order_status, COUNT(*) as aggregate')->groupBy('order_status')->pluck('aggregate', 'order_status');
        $active = (int) $counts->get('confirmed', 0) + (int) $counts->get('processing', 0) + (int) $counts->get('ready_to_ship', 0) + (int) $counts->get('dispatched', 0);

        return [
            ['label' => 'Pending', 'count' => (int) $counts->get('pending', 0), 'color' => '#f59e0b'],
            ['label' => 'In progress', 'count' => $active, 'color' => '#4f46e5'],
            ['label' => 'Delivered', 'count' => (int) $counts->get('delivered', 0), 'color' => '#10b981'],
            ['label' => 'Closed', 'count' => (int) $counts->get('cancelled', 0) + (int) $counts->get('returned', 0), 'color' => '#94a3b8'],
        ];
    }

    private function nonNegative(string $amount): string
    {
        return str_starts_with($amount, '-') ? '0.00' : $amount;
    }

    private function sumColumn($query, string $column): string
    {
        $total = '0.00';

        foreach ($query->pluck($column) as $amount) {
            $total = Money::add($total, (string) $amount);
        }

        return $total;
    }

    private function sumPayments(string $status, string $from, string $to): string
    {
        $total = '0.00';
        $amounts = Payment::query()
            ->where('status', $status)
            ->whereDate('payment_date', '>=', $from)
            ->whereDate('payment_date', '<=', $to)
            ->pluck('amount');

        foreach ($amounts as $amount) {
            $total = Money::add($total, (string) $amount);
        }

        return $total;
    }

    /**
     * @return array<int, array{name: string, quantity: int}>
     */
    private function topProducts(string $from, string $to): array
    {
        return OrderItem::query()
            ->selectRaw('product_name_snapshot as name, SUM(quantity) as quantity')
            ->whereHas('order', function ($query) use ($from, $to): void {
                $query->whereIn('order_status', config('socialorder.sales_statuses'))
                    ->whereDate('order_date', '>=', $from)
                    ->whereDate('order_date', '<=', $to);
            })
            ->groupBy('product_name_snapshot')
            ->orderByDesc('quantity')
            ->limit(5)
            ->get()
            ->map(fn ($row) => ['name' => $row->name, 'quantity' => (int) $row->quantity])
            ->all();
    }
}
