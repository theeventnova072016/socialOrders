@php
    $trend = $metrics['trend'] ?? [];
    $trendMax = max(array_merge([1], array_column($trend, 'count')));
    $chartPoints = [];
    $pointCount = max(1, count($trend) - 1);
    foreach ($trend as $index => $point) {
        $x = 42 + ($index * (506 / $pointCount));
        $y = 150 - (($point['count'] / $trendMax) * 112);
        $chartPoints[] = round($x, 1).','.round($y, 1);
    }
    $linePoints = implode(' ', $chartPoints);
    $areaPoints = '42,150 '.$linePoints.' 548,150';
    $statusTotal = array_sum(array_column($metrics['status_mix'] ?? [], 'count'));
    $statusStops = [];
    $offset = 0;
    if ($statusTotal > 0) {
        foreach ($metrics['status_mix'] as $slice) {
            if ($slice['count'] === 0) continue;
            $next = $offset + ($slice['count'] / $statusTotal * 100);
            $statusStops[] = $slice['color'].' '.round($offset, 2).'% '.round($next, 2).'%';
            $offset = $next;
        }
    }
    $donutGradient = $statusStops ? 'conic-gradient('.implode(', ', $statusStops).')' : 'conic-gradient(#e2e8f0 0% 100%)';
    $productMax = max(array_merge([1], array_column($metrics['top_products'] ?? [], 'quantity')));
@endphp

<div class="space-y-7">
    <section class="flex flex-col gap-5 xl:flex-row xl:items-end xl:justify-between">
        <div><p class="text-xs font-semibold uppercase tracking-[0.16em] text-indigo-600">Your business at a glance</p><h1 class="mt-1 text-3xl font-semibold tracking-tight text-slate-950">Good day, {{ explode(' ', auth()->user()->name)[0] }} <span aria-hidden="true">✦</span></h1><p class="mt-2 text-sm text-slate-500">Here’s what’s happening across your orders and sales.</p></div>
        <div class="flex flex-wrap items-end gap-3">
            <form class="flex flex-wrap items-end gap-2 rounded-2xl border border-slate-200 bg-white p-2 shadow-sm">
                <label class="grid gap-1 px-1 text-[10px] font-semibold uppercase tracking-wide text-slate-400">From<input type="date" wire:model.live="from" class="rounded-lg border-slate-200 bg-slate-50 px-2.5 py-1.5 text-xs text-slate-700"></label>
                <label class="grid gap-1 px-1 text-[10px] font-semibold uppercase tracking-wide text-slate-400">To<input type="date" wire:model.live="to" class="rounded-lg border-slate-200 bg-slate-50 px-2.5 py-1.5 text-xs text-slate-700"></label>
            </form>
            <a href="{{ route('orders.create') }}" wire:navigate class="inline-flex items-center gap-2 rounded-xl bg-indigo-600 px-4 py-3 text-sm font-semibold text-white shadow-lg shadow-indigo-200 transition hover:-translate-y-0.5 hover:bg-indigo-500"><span class="grid size-5 place-items-center rounded-md bg-white/15 text-base leading-none">+</span>Create order</a>
        </div>
    </section>
    @if ($errors->any())<div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">{{ $errors->first() }}</div>@endif

    <section class="grid gap-4 sm:grid-cols-2 2xl:grid-cols-4">
        @foreach ([
            ['Orders', $metrics['orders'], 'In selected date range', 'M4 4h16v17H4z M8 2v4 M16 2v4 M4 9h16', 'bg-indigo-50 text-indigo-600'],
            ['Sales', \App\Support\Money::format($metrics['sales'], $metrics['currency']), 'Confirmed through delivered', 'M12 2v20 M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6', 'bg-violet-50 text-violet-600'],
            ['Collected', \App\Support\Money::format($metrics['paid'], $metrics['currency']), 'Payments less refunds', 'M3 6h18v13H3z M3 10h18 M7 15h4', 'bg-emerald-50 text-emerald-600'],
            ['Outstanding', \App\Support\Money::format($metrics['outstanding'], $metrics['currency']), 'Balance on eligible orders', 'M12 8v4l3 2 M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0', 'bg-amber-50 text-amber-600'],
        ] as [$label, $value, $caption, $icon, $tone])
            <article class="group relative overflow-hidden rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md"><div class="flex items-start justify-between"><div><p class="text-sm font-medium text-slate-500">{{ $label }}</p><p class="mt-2 text-2xl font-semibold tracking-tight text-slate-950">{{ $value }}</p></div><span class="grid size-11 place-items-center rounded-xl {{ $tone }}"><svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $icon }}" /></svg></span></div><p class="mt-3 text-xs text-slate-400">{{ $caption }}</p><div class="absolute inset-x-0 bottom-0 h-0.5 origin-left scale-x-0 bg-indigo-500 transition group-hover:scale-x-100"></div></article>
        @endforeach
    </section>

    <section class="grid gap-5 xl:grid-cols-[minmax(0,1.65fr)_minmax(18rem,0.75fr)]">
        <article class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
            <div class="flex flex-wrap items-start justify-between gap-3 px-5 pt-5 sm:px-7 sm:pt-7"><div><h2 class="text-base font-semibold text-slate-950">Order flow</h2><p class="mt-1 text-xs text-slate-500">New orders received over the last 7 days</p></div><span class="rounded-full bg-indigo-50 px-3 py-1.5 text-xs font-semibold text-indigo-700">{{ array_sum(array_column($trend, 'count')) }} orders</span></div>
            <div class="px-2 pb-2 pt-5 sm:px-5"><svg class="h-52 w-full overflow-visible" viewBox="0 0 590 178" role="img" aria-labelledby="order-flow-title order-flow-description" preserveAspectRatio="none"><title id="order-flow-title">Order flow over the last seven days</title><desc id="order-flow-description">Daily order count, from {{ $trend[0]['date'] ?? '' }} to {{ $trend[count($trend) - 1]['date'] ?? '' }}.</desc><defs><linearGradient id="orderFlowFill" x1="0" x2="0" y1="0" y2="1"><stop offset="0%" stop-color="#6366f1" stop-opacity=".22"/><stop offset="100%" stop-color="#6366f1" stop-opacity="0"/></linearGradient></defs>@foreach ([38, 94, 150] as $gridY)<line x1="42" y1="{{ $gridY }}" x2="548" y2="{{ $gridY }}" stroke="#e2e8f0" stroke-dasharray="4 6"/>@endforeach<polygon points="{{ $areaPoints }}" fill="url(#orderFlowFill)"/><polyline points="{{ $linePoints }}" fill="none" stroke="#4f46e5" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>@foreach ($trend as $index => $point)@php($dotX = 42 + ($index * (506 / $pointCount)))@php($dotY = 150 - (($point['count'] / $trendMax) * 112))<circle cx="{{ $dotX }}" cy="{{ $dotY }}" r="4" fill="#fff" stroke="#4f46e5" stroke-width="2.5"><title>{{ $point['label'] }}: {{ $point['count'] }} orders</title></circle>@endforeach</svg><div class="-mt-1 grid grid-cols-7 px-5 text-center text-[10px] font-medium text-slate-400">@foreach ($trend as $point)<span>{{ $point['label'] }}</span>@endforeach</div></div>
        </article>

        <article class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm sm:p-7"><div><h2 class="text-base font-semibold text-slate-950">Order status</h2><p class="mt-1 text-xs text-slate-500">Current status distribution</p></div><div class="mt-6 flex items-center justify-center gap-6 sm:justify-start xl:flex-col 2xl:flex-row"><div class="relative grid size-40 shrink-0 place-items-center rounded-full" style="background: {{ $donutGradient }}"><div class="grid size-28 place-items-center rounded-full bg-white shadow-inner"><div class="text-center"><p class="text-2xl font-semibold text-slate-950">{{ $statusTotal }}</p><p class="text-[10px] font-medium uppercase tracking-wide text-slate-400">orders</p></div></div></div><div class="w-full space-y-3">@foreach ($metrics['status_mix'] as $slice)<div class="flex items-center gap-2.5"><span class="size-2.5 rounded-full" style="background-color: {{ $slice['color'] }}"></span><span class="flex-1 text-xs text-slate-500">{{ $slice['label'] }}</span><span class="text-xs font-semibold text-slate-800">{{ $slice['count'] }}</span></div>@endforeach</div></div></article>
    </section>

    <section class="grid gap-5 2xl:grid-cols-[minmax(0,1.5fr)_minmax(19rem,0.8fr)]">
        <article class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm"><div class="flex items-center justify-between border-b border-slate-100 px-5 py-4 sm:px-6"><div><h2 class="text-sm font-semibold text-slate-950">Recent orders</h2><p class="mt-1 text-xs text-slate-500">Latest activity from your workspace</p></div><a href="{{ route('orders.index') }}" wire:navigate class="rounded-lg px-3 py-2 text-xs font-semibold text-indigo-600 hover:bg-indigo-50">View all <span aria-hidden="true">→</span></a></div><div class="overflow-x-auto"><table class="w-full min-w-[600px] text-left"><thead class="bg-slate-50/80 text-[10px] font-semibold uppercase tracking-wider text-slate-400"><tr><th class="px-5 py-3">Order</th><th class="px-5 py-3">Customer</th><th class="px-5 py-3">Date</th><th class="px-5 py-3">Status</th><th class="px-5 py-3 text-right">Total</th></tr></thead><tbody class="divide-y divide-slate-100">@forelse ($metrics['recent'] as $order)<tr class="transition hover:bg-slate-50/80"><td class="px-5 py-3.5"><a href="{{ route('orders.show', $order) }}" wire:navigate class="text-xs font-semibold text-indigo-700 hover:text-indigo-900">{{ $order->order_number }}</a></td><td class="px-5 py-3.5 text-xs font-medium text-slate-700">{{ $order->customer->name }}</td><td class="px-5 py-3.5 text-xs text-slate-500">{{ $order->order_date->format('M j, Y') }}</td><td class="px-5 py-3.5"><span class="rounded-full bg-slate-100 px-2.5 py-1 text-[10px] font-semibold text-slate-600">{{ $order->order_status->label() }}</span></td><td class="px-5 py-3.5 text-right text-xs font-semibold text-slate-800">{{ \App\Support\Money::format((string) $order->total, $metrics['currency']) }}</td></tr>@empty<tr><td colspan="5" class="px-5 py-14 text-center"><span class="mx-auto grid size-11 place-items-center rounded-2xl bg-slate-100 text-slate-400">▤</span><p class="mt-3 text-sm font-semibold text-slate-700">No orders yet</p><p class="mt-1 text-xs text-slate-400">Create your first order to see activity here.</p><a href="{{ route('orders.create') }}" wire:navigate class="mt-3 inline-flex text-xs font-semibold text-indigo-600">Create an order</a></td></tr>@endforelse</tbody></table></div></article>

        <article class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6"><div class="flex items-start justify-between"><div><h2 class="text-sm font-semibold text-slate-950">Top products</h2><p class="mt-1 text-xs text-slate-500">Units sold in selected range</p></div><a href="{{ route('products.index') }}" wire:navigate class="text-xs font-semibold text-indigo-600">Catalogue →</a></div><div class="mt-5 space-y-4">@forelse ($metrics['top_products'] as $product)<div><div class="mb-1.5 flex items-center justify-between gap-3"><span class="truncate text-xs font-medium text-slate-700">{{ $product['name'] }}</span><span class="shrink-0 text-[11px] font-semibold text-slate-500">{{ $product['quantity'] }}</span></div><div class="h-2 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full bg-gradient-to-r from-indigo-500 to-violet-500" style="width: {{ max(8, $product['quantity'] / $productMax * 100) }}%"></div></div></div>@empty<div class="rounded-2xl border border-dashed border-slate-200 py-10 text-center"><span class="text-xl text-slate-300">◇</span><p class="mt-2 text-xs text-slate-500">No product sales in this range.</p></div>@endforelse</div></article>
    </section>
</div>
