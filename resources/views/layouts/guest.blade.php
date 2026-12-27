<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Laravel') }}</title>
        <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
        <link rel="alternate icon" href="{{ asset('favicon.ico') }}" sizes="any">
        <link rel="apple-touch-icon" href="{{ asset('favicon-180.png') }}">

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans text-slate-900 antialiased">
        <div class="relative flex min-h-screen flex-col overflow-hidden bg-slate-50">
            <div class="pointer-events-none absolute -left-32 -top-32 h-96 w-96 rounded-full bg-indigo-100/70 blur-3xl"></div>
            <div class="pointer-events-none absolute -bottom-40 -right-24 h-[28rem] w-[28rem] rounded-full bg-violet-100/60 blur-3xl"></div>

            <header class="relative mx-auto flex w-full max-w-6xl items-center justify-between px-5 py-6 sm:px-8">
                <a href="{{ route('home') }}" wire:navigate class="flex items-center gap-3 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">
                    <span class="grid h-10 w-10 place-items-center rounded-xl bg-indigo-600 text-lg font-bold text-white shadow-sm">S</span>
                    <span class="text-lg font-semibold tracking-tight text-slate-900">SocialOrder</span>
                </a>

                <nav aria-label="Account" class="flex items-center gap-2 text-sm font-medium">
                    <a href="{{ route('login') }}" wire:navigate @class(['rounded-lg px-3 py-2 transition', 'bg-white text-indigo-700 shadow-sm ring-1 ring-slate-200' => request()->routeIs('login'), 'text-slate-600 hover:bg-white hover:text-slate-900' => ! request()->routeIs('login')])>Sign in</a>
                    <a href="{{ route('register') }}" wire:navigate @class(['rounded-lg px-3 py-2 transition', 'bg-indigo-600 text-white shadow-sm hover:bg-indigo-500' => request()->routeIs('register'), 'text-slate-600 hover:bg-white hover:text-slate-900' => ! request()->routeIs('register')])>Create account</a>
                </nav>
            </header>

            <main class="relative flex flex-1 items-center justify-center px-5 pb-12 pt-6 sm:px-8 sm:pt-10">
                <div class="w-full max-w-md">
                    {{ $slot }}
                    <p class="mt-6 text-center text-xs text-slate-500">Manage customers, products, orders, and payments in one place.</p>
                </div>
            </main>
        </div>
    </body>
</html>
