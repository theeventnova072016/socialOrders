<?php

namespace App\Livewire\Platform;

use App\Exceptions\DomainException;
use App\Services\SubscriptionService;
use Carbon\CarbonPeriod;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class PlatformDashboard extends Component
{
    public string $suspensionReason = '';

    public string $trialBusinessId = '';

    public string $trialPlanId = '';

    public string $trialDays = '14';

    public function setSuspended(int $businessId, bool $suspended): void
    {
        $this->assertAdmin();
        if ($suspended && trim($this->suspensionReason) === '') {
            $this->addError('suspensionReason', 'Enter a reason before suspending a business.');

            return;
        }

        DB::transaction(function () use ($businessId, $suspended): void {
            $business = DB::table('businesses')->where('id', $businessId)->lockForUpdate()->first();
            abort_unless($business, 404);
            if ((bool) $business->is_suspended === $suspended) {
                return;
            }
            $reason = $suspended ? trim($this->suspensionReason) : 'Reactivated by platform administrator';
            DB::table('businesses')->where('id', $businessId)->update([
                'is_suspended' => $suspended,
                'suspension_reason' => $suspended ? $reason : null,
                'suspended_at' => $suspended ? now() : null,
                'suspended_by' => $suspended ? auth()->id() : null,
                'updated_at' => now(),
            ]);
            DB::table('platform_business_status_history')->insert([
                'business_id' => $businessId, 'is_suspended' => $suspended, 'reason' => $reason,
                'actor_id' => auth()->id(), 'created_at' => now(),
            ]);
            DB::table('platform_admin_activity_logs')->insert([
                'user_id' => auth()->id(), 'action' => $suspended ? 'business.suspended' : 'business.reactivated',
                'subject_type' => 'business', 'subject_id' => $businessId, 'reason' => $reason, 'created_at' => now(),
            ]);
        }, 3);
        $this->suspensionReason = '';
        session()->flash('status', $suspended ? 'Business suspended and the reason was logged.' : 'Business reactivated and the action was logged.');
    }

    public function setIntegrationAvailable(string $provider, bool $available): void
    {
        $this->assertAdmin();
        $integration = DB::table('platform_integrations')->where('provider', $provider)->first();
        abort_unless($integration, 404);
        DB::table('platform_integrations')->where('provider', $provider)->update(['is_available' => $available, 'updated_by' => auth()->id(), 'updated_at' => now()]);
        DB::table('platform_admin_activity_logs')->insert([
            'user_id' => auth()->id(), 'action' => $available ? 'integration.available' : 'integration.unavailable',
            'subject_type' => 'platform_integration', 'subject_id' => $integration->id,
            'safe_metadata' => json_encode(['provider' => $provider]), 'created_at' => now(),
        ]);
    }

    public function grantTrial(SubscriptionService $subscriptions): void
    {
        $this->assertAdmin();
        $data = $this->validate([
            'trialBusinessId' => ['required', 'integer', Rule::exists('businesses', 'id')],
            'trialPlanId' => ['required', 'integer', Rule::exists('subscription_plans', 'id')->where('is_active', true)],
            'trialDays' => ['required', 'integer', 'min:1', 'max:90'],
        ]);
        try {
            $subscriptions->grantTrial((int) $data['trialBusinessId'], (int) $data['trialPlanId'], (int) $data['trialDays'], auth()->user());
            session()->flash('status', 'Trial granted and logged. No payment was recorded.');
        } catch (DomainException $exception) {
            $this->addError('trialBusinessId', $exception->getMessage());
        }
    }

    public function render(): View
    {
        $this->assertAdmin();
        $platformStats = [
            'businesses' => DB::table('businesses')->count(),
            'active' => DB::table('businesses')->where('is_suspended', false)->count(),
            'suspended' => DB::table('businesses')->where('is_suspended', true)->count(),
            'orders' => DB::table('orders')->count(),
            'customers' => DB::table('customers')->count(),
            'paid_plans' => DB::table('business_subscriptions')->whereIn('status', ['active', 'trialing'])->count(),
        ];
        $trendEnd = now()->startOfDay();
        $trendStart = $trendEnd->copy()->subDays(6);
        $businessTrendCounts = [];
        foreach (CarbonPeriod::create($trendStart, $trendEnd) as $day) {
            $businessTrendCounts[$day->toDateString()] = 0;
        }
        foreach (DB::table('businesses')->whereDate('created_at', '>=', $trendStart)->whereDate('created_at', '<=', $trendEnd)->get(['created_at']) as $businessRow) {
            $date = Carbon::parse($businessRow->created_at)->toDateString();
            if (array_key_exists($date, $businessTrendCounts)) {
                $businessTrendCounts[$date]++;
            }
        }
        $platformStats['trend'] = collect($businessTrendCounts)->map(fn (int $count, string $date): array => ['label' => Carbon::parse($date)->format('D'), 'count' => $count])->values()->all();
        $businesses = DB::table('businesses as business')
            ->leftJoin('business_subscriptions as subscription', 'subscription.business_id', '=', 'business.id')
            ->leftJoin('subscription_plans as plan', 'plan.id', '=', 'subscription.subscription_plan_id')
            ->orderByDesc('business.id')->limit(100)
            ->get([
                'business.id', 'business.name', 'business.city', 'business.created_at', 'business.is_suspended', 'business.suspension_reason',
                'plan.name as plan_name', 'subscription.status as subscription_status',
                DB::raw('(select count(*) from orders where orders.business_id = business.id) as orders_count'),
                DB::raw('(select count(*) from customers where customers.business_id = business.id) as customers_count'),
                DB::raw("(select count(*) from business_users where business_users.business_id = business.id and business_users.is_active = 1 and business_users.role != 'owner') as staff_count"),
            ]);
        $integrations = DB::table('platform_integrations')->orderBy('category')->orderBy('display_name')->get();
        $plans = DB::table('subscription_plans')->where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $history = DB::table('platform_admin_activity_logs as log')
            ->leftJoin('users', 'users.id', '=', 'log.user_id')
            ->orderByDesc('log.id')->limit(30)
            ->get(['log.action', 'log.subject_type', 'log.subject_id', 'log.reason', 'log.created_at', 'users.name as actor_name']);
        $planDistribution = DB::table('business_subscriptions as subscription')
            ->join('subscription_plans as plan', 'plan.id', '=', 'subscription.subscription_plan_id')
            ->select('plan.name', DB::raw('COUNT(*) as businesses_count'))
            ->groupBy('plan.id', 'plan.name')->orderByDesc('businesses_count')->get();

        return view('livewire.platform.platform-dashboard', compact('businesses', 'integrations', 'history', 'plans', 'platformStats', 'planDistribution'));
    }

    private function assertAdmin(): void
    {
        abort_unless(DB::table('platform_admins')->where('user_id', auth()->id())->exists(), 403);
    }
}
