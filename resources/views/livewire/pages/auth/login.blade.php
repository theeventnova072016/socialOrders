<?php

use App\Livewire\Forms\LoginForm;
use Illuminate\Support\Facades\Session;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.guest')] class extends Component
{
    public LoginForm $form;

    /**
     * Handle an incoming authentication request.
     */
    public function login(): void
    {
        $this->validate();

        $this->form->authenticate();

        Session::regenerate();

        $this->redirectIntended(default: route('dashboard', absolute: false), navigate: true);
    }
}; ?>

<div>
    <div class="mb-7">
        <p class="text-sm font-semibold text-indigo-700">Welcome back</p>
        <h1 class="mt-2 text-2xl font-semibold tracking-tight text-slate-900">Sign in to your account</h1>
        <p class="mt-2 text-sm leading-6 text-slate-600">Pick up where you left off and manage your business orders.</p>
    </div>

    <!-- Session Status -->
    <x-auth-session-status class="mb-4" :status="session('status')" />

    <form wire:submit="login">
        <!-- Email Address -->
        <div>
            <x-input-label for="email" :value="__('Email')" />
            <x-text-input wire:model="form.email" id="email" class="block mt-1 w-full" type="email" name="email" required autofocus autocomplete="username" />
            <x-input-error :messages="$errors->get('form.email')" class="mt-2" />
        </div>

        <!-- Password -->
        <div class="mt-4">
            <x-input-label for="password" :value="__('Password')" />

            <x-text-input wire:model="form.password" id="password" class="block mt-1 w-full"
                            type="password"
                            name="password"
                            required autocomplete="current-password" />

            <x-input-error :messages="$errors->get('form.password')" class="mt-2" />
        </div>

        <!-- Remember Me -->
        <div class="block mt-4">
            <label for="remember" class="inline-flex items-center">
                <input wire:model="form.remember" id="remember" type="checkbox" class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500" name="remember">
                <span class="ms-2 text-sm text-gray-600">{{ __('Remember me') }}</span>
            </label>
        </div>

        <div class="mt-5 flex items-center justify-between gap-3">
            @if (Route::has('password.request'))
                <a class="text-sm font-medium text-slate-600 underline decoration-slate-300 underline-offset-4 transition hover:text-indigo-700" href="{{ route('password.request') }}" wire:navigate>
                    {{ __('Forgot your password?') }}
                </a>
            @endif

            <x-primary-button class="rounded-lg border-indigo-600 bg-indigo-600 px-5 py-3 text-xs shadow-sm hover:border-indigo-500 hover:bg-indigo-500 focus:bg-indigo-500 active:bg-indigo-700">
                {{ __('Sign in') }}
            </x-primary-button>
        </div>
    </form>

    <p class="mt-7 border-t border-slate-100 pt-5 text-center text-sm text-slate-600">
        New to SocialOrder?
        <a class="font-semibold text-indigo-700 underline decoration-indigo-200 underline-offset-4 hover:text-indigo-900" href="{{ route('register') }}" wire:navigate>Create an account</a>
    </p>
</div>
