<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Queries\OrderFilter;
use App\Support\BusinessPermissions;
use App\Support\CurrentBusiness;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportController extends Controller
{
    public function ordersCsv(Request $request): StreamedResponse
    {
        Gate::authorize('viewAny', Order::class);
        abort_unless(app(BusinessPermissions::class)->allows($request->user(), 'reports.export'), 403);
        $filter = $this->filter($request);
        $business = app(CurrentBusiness::class)->require();

        return response()->streamDownload(function () use ($filter): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Order number', 'Customer name', 'Phone', 'Date', 'Source', 'Items', 'Total (PKR)', 'Paid (PKR)', 'Outstanding (PKR)', 'Payment status', 'Order status']);

            foreach ($filter->apply(Order::query()->with(['customer', 'items']))->lazyById(500) as $order) {
                $items = $order->items->map(fn ($item) => $item->product_name_snapshot.' '.$item->variant_description_snapshot.' x'.$item->quantity)->implode('; ');
                fputcsv($output, [
                    $order->order_number,
                    $order->customer->name,
                    $order->customer->phone,
                    $order->order_date->toDateString(),
                    $order->order_source,
                    $items,
                    $order->total,
                    $order->amount_paid,
                    $order->outstanding(),
                    $order->payment_status->label(),
                    $order->order_status->label(),
                ]);
            }

            fclose($output);
        }, $business->slug.'-orders.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function ordersPdf(Request $request)
    {
        Gate::authorize('viewAny', Order::class);
        abort_unless(app(BusinessPermissions::class)->allows($request->user(), 'reports.export'), 403);
        $business = app(CurrentBusiness::class)->require();
        $orders = $this->filter($request)->apply(Order::query()->with(['customer', 'items']))->get();

        return Pdf::loadView('exports.orders', [
            'business' => $business,
            'orders' => $orders,
            'exportedAt' => now($business->timezone)->format('Y-m-d H:i'),
        ])->download($business->slug.'-orders.pdf');
    }

    public function salesCsv(Request $request): StreamedResponse
    {
        Gate::authorize('viewAny', Order::class);
        abort_unless(app(BusinessPermissions::class)->allows($request->user(), 'reports.export'), 403);
        [$from, $to] = $this->dates($request);
        $business = app(CurrentBusiness::class)->require();

        return response()->streamDownload(function () use ($from, $to): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Date', 'Orders', 'Sales (PKR)', 'Paid (PKR)', 'Outstanding (PKR)']);
            $orders = Order::query()
                ->whereIn('order_status', config('socialorder.sales_statuses'))
                ->whereDate('order_date', '>=', $from)
                ->whereDate('order_date', '<=', $to)
                ->selectRaw('order_date, COUNT(*) as orders_count, SUM(total) as sales_total, SUM(amount_paid) as paid_total')
                ->groupBy('order_date')
                ->orderBy('order_date')
                ->get();

            foreach ($orders as $row) {
                $sales = (string) $row->sales_total;
                $paid = (string) $row->paid_total;
                fputcsv($output, [$row->order_date, $row->orders_count, $sales, $paid, bcsub($sales, $paid, 2)]);
            }

            fclose($output);
        }, $business->slug.'-sales.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function salesPdf(Request $request)
    {
        Gate::authorize('viewAny', Order::class);
        abort_unless(app(BusinessPermissions::class)->allows($request->user(), 'reports.export'), 403);
        [$from, $to] = $this->dates($request);
        $business = app(CurrentBusiness::class)->require();
        $rows = Order::query()
            ->whereIn('order_status', config('socialorder.sales_statuses'))
            ->whereDate('order_date', '>=', $from)
            ->whereDate('order_date', '<=', $to)
            ->selectRaw('order_date, COUNT(*) as orders_count, SUM(total) as sales_total, SUM(amount_paid) as paid_total')
            ->groupBy('order_date')
            ->orderBy('order_date')
            ->get();

        return Pdf::loadView('exports.sales', compact('business', 'rows', 'from', 'to'))
            ->download($business->slug.'-sales.pdf');
    }

    private function filter(Request $request): OrderFilter
    {
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'orderStatus' => ['nullable', 'string', 'in:pending,confirmed,processing,ready_to_ship,dispatched,delivered,cancelled,returned'],
            'paymentStatus' => ['nullable', 'string', 'in:unpaid,partially_paid,paid,refunded'],
            'source' => ['nullable', 'string', 'in:whatsapp,instagram,facebook,phone,other'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        return new OrderFilter(
            $data['search'] ?? null,
            $data['orderStatus'] ?? null,
            $data['paymentStatus'] ?? null,
            $data['source'] ?? null,
            $data['from'] ?? null,
            $data['to'] ?? null,
        );
    }

    /** @return array{string, string} */
    private function dates(Request $request): array
    {
        $data = $request->validate([
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from'],
        ]);

        return [$data['from'], $data['to']];
    }
}
