<?php

use App\Livewire\Actions\Logout;
use App\Support\BusinessPermissions;
use App\Support\CurrentBusiness;
use Illuminate\Support\Facades\DB;
use Livewire\Volt\Component;

new class extends Component
{
    public function logout(Logout $logout): void
    {
        $logout();
        $this->redirect('/', navigate: true);
    }
}; ?>

@php
    $permission = app(BusinessPermissions::class);
    $business = app(CurrentBusiness::class)->get();
    $links = [
        ['section' => 'WORKSPACE', 'items' => [
            ['label' => 'Overview', 'route' => 'dashboard', 'match' => 'dashboard', 'icon' => 'M3 3h8v8H3z M13 3h8v5h-8z M13 10h8v11h-8z M3 13h8v8H3z', 'show' => true],
        ]],
        ['section' => 'OPERATIONS', 'items' => [
            ['label' => 'Orders', 'route' => 'orders.index', 'match' => 'orders.*', 'icon' => 'M7 3h10l4 4v14H3V3h4z M7 3v5h10V3 M7 12h10 M7 16h7', 'show' => $permission->allows(auth()->user(), 'orders.view')],
            ['label' => 'Social inbox', 'route' => 'inbox.index', 'match' => 'inbox.*', 'icon' => 'M4 5h16v12H8l-4 4V5z M8 10h8 M8 13h5', 'show' => $permission->allows(auth()->user(), 'inbox.view')],
            ['label' => 'Customers', 'route' => 'customers.index', 'match' => 'customers.*', 'icon' => 'M16 20v-1a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v1 M9.5 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8 M17 11a4 4 0 0 0 0-8 M21 20v-1a4 4 0 0 0-3-3.87', 'show' => $permission->allows(auth()->user(), 'customers.view')],
            ['label' => 'Products', 'route' => 'products.index', 'match' => 'products.*', 'icon' => 'M12 3 3 8l9 5 9-5-9-5z M3 8v8l9 5 9-5V8 M12 13v8', 'show' => $permission->allows(auth()->user(), 'products.view')],
            ['label' => 'Warehouses', 'route' => 'warehouses.index', 'match' => 'warehouses.*', 'icon' => 'M3 9 12 4l9 5v11H3z M8 20v-7h8v7 M3 9h18', 'show' => $permission->allows(auth()->user(), 'inventory.view')],
            ['label' => 'Settlements', 'route' => 'settlements.index', 'match' => 'settlements.*', 'icon' => 'M3 6h18v13H3z M3 10h18 M7 15h4 M7 3v6', 'show' => (int) ($business?->owner_id ?? 0) === (int) auth()->id()],
        ]],
        ['section' => 'INSIGHTS', 'items' => [
            ['label' => 'Reports', 'route' => 'reports.index', 'match' => 'reports.*', 'icon' => 'M4 19V9 M10 19V4 M16 19v-6 M22 19H2', 'show' => $permission->allows(auth()->user(), 'reports.view')],
        ]],
        ['section' => 'MANAGE', 'items' => [
            ['label' => 'Team members', 'route' => 'staff.index', 'match' => 'staff.*', 'icon' => 'M16 20v-1a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v1 M9.5 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8 M19 8v6 M16 11h6', 'show' => (int) ($business?->owner_id ?? 0) === (int) auth()->id()],
            ['label' => 'Configuration', 'route' => 'settings.edit', 'match' => 'settings.*', 'icon' => 'M12 8a4 4 0 1 0 0 8 4 4 0 0 0 0-8z M19.4 15a7.8 7.8 0 0 0 .1-6l2-1.5-2-3.5-2.4 1a8 8 0 0 0-5.2-1.5L11 1H7l-.9 2.5A8 8 0 0 0 3 7L.7 8.5l2 3.5 2.4-.7a8 8 0 0 0 3.9 2.2L9.5 16H14l.8-2.5a8 8 0 0 0 4.6-3.5', 'show' => (int) ($business?->owner_id ?? 0) === (int) auth()->id()],
            ['label' => 'Subscription', 'route' => 'subscription.index', 'match' => 'subscription.*', 'icon' => 'M3 6h18v13H3z M3 10h18 M7 15h4 M7 3v6', 'show' => (int) ($business?->owner_id ?? 0) === (int) auth()->id()],
        ]],
    ];
    $isPlatformAdmin = DB::table('platform_admins')->where('user_id', auth()->id())->exists();
    $initials = collect(explode(' ', auth()->user()->name))->filter()->take(2)->map(fn ($part) => mb_substr($part, 0, 1))->implode('');
@endphp

<div>
<div class="fixed inset-0 z-30 bg-slate-950/50 transition-opacity lg:hidden" x-cloak x-show="sidebarOpen" @click="sidebarOpen = false" aria-hidden="true"></div>

<aside class="fixed inset-y-0 left-0 z-40 flex w-[17rem] -translate-x-full flex-col border-r border-slate-800 bg-slate-950 text-slate-200 transition-transform duration-200 lg:translate-x-0" :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'" aria-label="Main navigation">
    <div class="flex h-[76px] items-center justify-between border-b border-white/10 px-5">
        <a href="{{ route('dashboard') }}" wire:navigate class="flex items-center gap-3" @click="sidebarOpen = false">
            <span class="grid size-10 place-items-center rounded-xl bg-indigo-500 text-lg font-bold text-white shadow-lg shadow-indigo-950/40">S</span>
            <span><span class="block text-sm font-bold tracking-wide text-white">SocialOrder</span><span class="block text-[10px] font-medium uppercase tracking-[0.18em] text-slate-500">Merchant workspace</span></span>
        </a>
        <button type="button" class="rounded-lg p-2 text-slate-400 hover:bg-white/10 lg:hidden" @click="sidebarOpen = false" aria-label="Close navigation">✕</button>
    </div>

    @if ($business)
        <div class="mx-3 mt-4 rounded-xl border border-white/10 bg-white/[0.04] px-3 py-3">
            <div class="flex items-center gap-3"><span class="grid size-9 shrink-0 place-items-center rounded-lg bg-indigo-500/15 text-xs font-bold text-indigo-300">{{ mb_strtoupper(mb_substr($business->name, 0, 1)) }}</span><span class="min-w-0"><span class="block truncate text-xs font-semibold text-white">{{ $business->name }}</span><span class="mt-0.5 block text-[10px] text-slate-500">{{ ucfirst(app(BusinessPermissions::class)->role(auth()->user()) ?? 'member') }} workspace</span></span><span class="ml-auto size-2 rounded-full bg-emerald-400" title="Workspace active"></span></div>
        </div>
    @endif

    <nav class="sidebar-scroll mt-4 flex-1 space-y-5 overflow-y-auto px-3 pb-4" aria-label="Workspace sections">
        @foreach ($links as $group)
            @php($visibleItems = array_filter($group['items'], fn ($item) => $item['show']))
            @if (count($visibleItems))
                <div>
                    <p class="mb-2 px-3 text-[10px] font-semibold tracking-[0.17em] text-slate-500">{{ $group['section'] }}</p>
                    <div class="space-y-1">
                        @foreach ($visibleItems as $item)
                            <a href="{{ route($item['route']) }}" wire:navigate @click="sidebarOpen = false" @class(['group flex items-center gap-3 rounded-xl px-3 py-2.5 text-[13px] font-medium transition', 'bg-indigo-500 text-white shadow-md shadow-indigo-950/40' => request()->routeIs($item['match']), 'text-slate-400 hover:bg-white/[0.06] hover:text-white' => ! request()->routeIs($item['match'])])>
                                <svg class="size-[18px] shrink-0 {{ request()->routeIs($item['match']) ? 'text-white' : 'text-slate-500 group-hover:text-indigo-300' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $item['icon'] }}" /></svg>
                                <span>{{ $item['label'] }}</span>
                                @if ($item['route'] === 'inbox.index')<span class="ml-auto rounded-full bg-white/10 px-2 py-0.5 text-[10px] text-indigo-100">Inbox</span>@endif
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif
        @endforeach

        @if ($isPlatformAdmin)
            <div><p class="mb-2 px-3 text-[10px] font-semibold tracking-[0.17em] text-slate-500">PLATFORM</p><div class="space-y-1"><a href="{{ route('platform.dashboard') }}" wire:navigate @click="sidebarOpen = false" @class(['group flex items-center gap-3 rounded-xl px-3 py-2.5 text-[13px] font-medium transition', 'bg-white/10 text-white' => request()->routeIs('platform.*'), 'text-slate-400 hover:bg-white/[0.06] hover:text-white' => ! request()->routeIs('platform.*')])><svg class="size-[18px] text-slate-500 group-hover:text-indigo-300" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3h18v18H3z M8 8h8 M8 12h8 M8 16h5" /></svg>Platform admin</a></div></div>
        @endif
    </nav>

    <div class="border-t border-white/10 p-3">
        <a href="{{ route('profile') }}" wire:navigate class="flex items-center gap-3 rounded-xl px-3 py-2.5 hover:bg-white/[0.06]" @click="sidebarOpen = false">
            <span class="grid size-9 place-items-center rounded-full bg-slate-800 text-xs font-bold text-white">{{ mb_strtoupper($initials) }}</span><span class="min-w-0 flex-1"><span class="block truncate text-xs font-semibold text-white">{{ auth()->user()->name }}</span><span class="block truncate text-[10px] text-slate-500">{{ auth()->user()->email }}</span></span><svg class="size-4 text-slate-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M9 18l6-6-6-6" /></svg>
        </a>
        <button wire:click="logout" class="mt-1 flex w-full items-center gap-3 rounded-xl px-3 py-2 text-left text-xs font-medium text-slate-500 hover:bg-rose-500/10 hover:text-rose-300"><svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 17l5-5-5-5 M15 12H3 M12 3h6a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-6" /></svg>Sign out</button>
    </div>
</aside>
</div>
