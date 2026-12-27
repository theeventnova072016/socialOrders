<div class="space-y-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div><p class="text-sm font-medium text-indigo-700">People who order from you</p><h1 class="mt-1 text-2xl font-semibold tracking-tight">Customers</h1></div>
        <a href="{{ route('customers.create') }}" wire:navigate class="inline-flex justify-center rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-indigo-500">Add customer</a>
    </div>
    <div class="grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:grid-cols-[1fr_14rem]">
        <label class="grid gap-1 text-xs font-semibold text-slate-600">Search by name or phone<input wire:model.live.debounce.300ms="search" type="search" placeholder="Name or 0300…" class="rounded-lg border-slate-300 text-sm"></label>
        <label class="grid gap-1 text-xs font-semibold text-slate-600">City<select wire:model.live="city" class="rounded-lg border-slate-300 text-sm"><option value="">All cities</option>@foreach ($cities as $option)<option value="{{ $option }}">{{ $option }}</option>@endforeach</select></label>
    </div>
    <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="overflow-x-auto"><table class="min-w-full divide-y divide-slate-200 text-sm"><thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500"><tr><th class="px-5 py-3">Customer</th><th class="px-5 py-3">Phone</th><th class="px-5 py-3">City</th><th class="px-5 py-3">Orders</th><th class="px-5 py-3"></th></tr></thead><tbody class="divide-y divide-slate-100">
            @forelse ($customers as $customer)
                <tr class="hover:bg-slate-50"><td class="px-5 py-4"><a href="{{ route('customers.show', $customer) }}" wire:navigate class="font-semibold text-indigo-700 hover:underline">{{ $customer->name }}</a><p class="mt-1 max-w-xs truncate text-xs text-slate-500">{{ $customer->address }}</p></td><td class="whitespace-nowrap px-5 py-4">{{ $customer->phone }}</td><td class="px-5 py-4">{{ $customer->city }}</td><td class="px-5 py-4">{{ $customer->orders_count }}</td><td class="whitespace-nowrap px-5 py-4 text-right"><a href="{{ route('customers.edit', $customer) }}" wire:navigate class="font-medium text-slate-600 hover:text-indigo-700">Edit</a><button wire:click="delete({{ $customer->id }})" wire:confirm="Delete this customer? Customers with orders cannot be deleted." class="ml-4 font-medium text-rose-700 hover:text-rose-900">Delete</button></td></tr>
            @empty
                <tr><td colspan="5" class="px-5 py-12 text-center"><p class="font-medium text-slate-700">No customers found</p><p class="mt-1 text-sm text-slate-500">Add a customer to start building order history.</p></td></tr>
            @endforelse
        </tbody></table></div>
        <div class="border-t border-slate-200 px-4 py-3">{{ $customers->links() }}</div>
    </div>
</div>
