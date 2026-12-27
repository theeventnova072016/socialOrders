<?php

namespace App\Livewire\Settings;

use App\Support\CurrentBusiness;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class BusinessSettings extends Component
{
    public string $name = '';

    public string $phone = '';

    public string $email = '';

    public string $address = '';

    public string $city = '';

    public string $timezone = 'Asia/Karachi';

    public function mount(CurrentBusiness $currentBusiness): void
    {
        $business = $currentBusiness->require();
        abort_unless((int) $business->owner_id === (int) auth()->id(), 403);
        $this->name = $business->name;
        $this->phone = $business->phone ?? '';
        $this->email = $business->email ?? '';
        $this->address = $business->address ?? '';
        $this->city = $business->city ?? '';
        $this->timezone = $business->timezone ?: 'Asia/Karachi';
    }

    public function save(CurrentBusiness $currentBusiness): void
    {
        $business = $currentBusiness->require();
        abort_unless((int) $business->owner_id === (int) auth()->id(), 403);

        $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:2000'],
            'city' => ['nullable', 'string', 'max:100'],
            'timezone' => ['required', 'timezone'],
        ]);

        $business->update([
            'name' => $this->name,
            'phone' => $this->phone ?: null,
            'email' => $this->email ?: null,
            'address' => $this->address ?: null,
            'city' => $this->city ?: null,
            'timezone' => $this->timezone,
        ]);

        session()->flash('status', 'Business settings saved.');
    }

    public function render(): View
    {
        $businessId = app(CurrentBusiness::class)->require()->id;
        $providers = [
            ['provider' => 'whatsapp_cloud_api', 'name' => 'WhatsApp', 'category' => 'Messaging', 'note' => 'Meta business account, app review, and server-side credentials required.'],
            ['provider' => 'instagram_messaging', 'name' => 'Instagram', 'category' => 'Messaging', 'note' => 'Eligible professional account and Meta permissions required.'],
            ['provider' => 'facebook_messenger', 'name' => 'Messenger', 'category' => 'Messaging', 'note' => 'Eligible Facebook Page and Meta permissions required.'],
            ['provider' => 'courier', 'name' => 'Courier service', 'category' => 'Shipping', 'note' => 'Manual shipment records are available; live booking needs a selected courier.'],
            ['provider' => 'ai_extraction', 'name' => 'AI extraction', 'category' => 'Automation', 'note' => 'Rule-based message extraction is active; an AI provider has not been configured.'],
            ['provider' => 'subscription_billing', 'name' => 'Subscription billing', 'category' => 'Billing', 'note' => 'Paid plan requests remain pending until a payment provider is configured.'],
        ];
        $connections = DB::table('integration_connections')->where('business_id', $businessId)->get()->keyBy('provider');
        $integrations = collect($providers)->map(function (array $provider) use ($connections): array {
            $connection = $connections->get($provider['provider']);

            return $provider + ['status' => $connection?->status ?: 'not_configured', 'verified_at' => $connection?->verified_at];
        });

        return view('livewire.settings.business-settings', compact('integrations'));
    }
}
