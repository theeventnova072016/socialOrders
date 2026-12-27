<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title>{{ config('app.name', 'SocialOrder') }}</title>
        <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
        <link rel="alternate icon" href="{{ asset('favicon.ico') }}" sizes="any">
        <link rel="apple-touch-icon" href="{{ asset('favicon-180.png') }}">
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700&display=swap" rel="stylesheet" />
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @livewireStyles
    </head>
    <body class="min-h-screen bg-slate-50 font-sans text-slate-900 antialiased">
        <div class="min-h-screen" x-data="{ sidebarOpen: false }" @keydown.escape.window="sidebarOpen = false">
            <livewire:layout.navigation />

            <div class="min-h-screen transition-[padding] duration-200 lg:pl-[17rem]">
                @php($currentBusiness = app(\App\Support\CurrentBusiness::class)->get())
                <header class="sticky top-0 z-20 flex h-[76px] items-center justify-between border-b border-slate-200/80 bg-white/90 px-4 backdrop-blur-xl sm:px-7 lg:px-9">
                    <div class="flex min-w-0 items-center gap-3">
                        <button type="button" @click="sidebarOpen = true" class="grid size-10 place-items-center rounded-xl border border-slate-200 bg-white text-slate-700 shadow-sm hover:bg-slate-50 lg:hidden" aria-label="Open navigation"><svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M4 6h16M4 12h16M4 18h16" /></svg></button>
                        <div class="min-w-0"><p class="text-[10px] font-semibold uppercase tracking-[0.15em] text-slate-400">{{ $currentBusiness?->name ?: 'SocialOrder' }}</p><p class="truncate text-sm font-semibold text-slate-800">{{ request()->routeIs('platform.*') ? 'Platform administration' : 'Business workspace' }}</p></div>
                    </div>
                    <div class="flex items-center gap-3 sm:gap-5">
                        <div class="hidden text-right sm:block"><p class="text-xs font-semibold text-slate-800">{{ now()->format('D, M j') }}</p><p class="text-[10px] text-slate-400">{{ now($currentBusiness?->timezone ?: 'Asia/Karachi')->format('g:i A') }}</p></div>
                        <a href="{{ route('profile') }}" wire:navigate class="flex items-center gap-2 rounded-full p-1.5 pr-2 hover:bg-slate-100" aria-label="Open profile"><span class="grid size-9 place-items-center rounded-full bg-gradient-to-br from-indigo-500 to-violet-600 text-xs font-bold text-white">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span><span class="hidden max-w-32 truncate text-xs font-semibold text-slate-700 md:block">{{ auth()->user()->name }}</span></a>
                    </div>
                </header>

                @if (isset($header))<div class="border-b border-slate-200 bg-white px-4 py-4 sm:px-7 lg:px-9">{{ $header }}</div>@endif

                <main class="mx-auto w-full max-w-[1600px] px-4 py-6 sm:px-7 sm:py-8 lg:px-9">
                    @if (session('status'))<div class="mb-5 flex items-center gap-3 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 shadow-sm" role="status"><span class="grid size-7 place-items-center rounded-full bg-emerald-100">✓</span><span>{{ session('status') }}</span></div>@endif
                    @if (session('error'))<div class="mb-5 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800 shadow-sm" role="alert">{{ session('error') }}</div>@endif
                    {{ $slot }}
                </main>
                <footer class="px-4 pb-6 text-center text-[11px] text-slate-400 sm:px-7 lg:px-9">SocialOrder <span class="mx-1">·</span> Secure workspace for your team</footer>
            </div>
        </div>
        @livewireScripts
    </body>
</html>
