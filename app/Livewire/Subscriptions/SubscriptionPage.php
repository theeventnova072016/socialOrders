<?php

namespace App\Livewire\Subscriptions;

use App\Services\PlanEntitlementService;
use App\Services\SubscriptionService;
use App\Support\CurrentBusiness;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class SubscriptionPage extends Component
{
    public string $planId = '';

    public string $billingPeriod = 'monthly';

    public string $requestKey = '';

    public function mount(): void
    {
        $business = app(CurrentBusiness::class)->require();
        abort_unless((int) $business->owner_id === (int) auth()->id(), 403);
        $this->requestKey = (string) Str::uuid();
    }

    public function requestPlan(SubscriptionService $subscriptions): void
    {
        $businessId = app(CurrentBusiness::class)->require()->id;
        $data = $this->validate([
            'planId' => ['required', 'integer', Rule::exists('subscription_plans', 'id')->where('is_active', true)],
            'billingPeriod' => ['required', 'in:monthly,yearly'],
            'requestKey' => ['required', 'uuid'],
        ]);

        try {
            $subscriptions->requestPlan((int) $data['planId'], $data['billingPeriod'], $this->requestKey, auth()->user());
            $plan = DB::table('subscription_plans')->where('id', $data['planId'])->first();
            $price = $data['billingPeriod'] === 'yearly' ? $plan->yearly_price : $plan->monthly_price;
            $this->requestKey = (string) Str::uuid();
            session()->flash('status', Money::compare((string) $price, '0.00') === 0
                ? 'Free plan activated. No payment was required.'
                : 'Plan request recorded as pending. Payment collection is not connected, so paid features were not activated.');
        } catch (\App\Exceptions\DomainException $exception) {
            $this->addError('planId', $exception->getMessage());
        }
    }

    public function render(): View
    {
        $businessId = app(CurrentBusiness::class)->require()->id;

        return view('livewire.subscriptions.subscription-page', [
            'subscription' => app(PlanEntitlementService::class)->subscription($businessId),
            'plans' => DB::table('subscription_plans')->where('is_active', true)->orderBy('monthly_price')->get(),
            'events' => DB::table('business_subscription_events as event')
                ->leftJoin('subscription_plans as plan', 'plan.id', '=', 'event.requested_plan_id')
                ->where('event.business_id', $businessId)->orderByDesc('event.id')->limit(20)
                ->get(['event.event_type', 'event.status', 'event.billing_period', 'event.created_at', 'plan.name as requested_plan_name']),
        ]);
    }
}
