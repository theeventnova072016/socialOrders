<?php

namespace App\Services;

use App\Exceptions\DomainException;
use Illuminate\Support\Facades\DB;

class PlanEntitlementService
{
    public function subscription(int $businessId): ?object
    {
        return DB::table('business_subscriptions as subscription')
            ->join('subscription_plans as plan', 'plan.id', '=', 'subscription.subscription_plan_id')
            ->where('subscription.business_id', $businessId)
            ->select('subscription.*', 'plan.name as plan_name', 'plan.description as plan_description', 'plan.monthly_price', 'plan.yearly_price', 'plan.entitlements', 'plan.is_active as plan_is_active')
            ->first();
    }

    /**
     * @return array{limits: array<string, int>, features: array<int|string, mixed>}
     */
    public function entitlements(int $businessId): array
    {
        $subscription = $this->subscription($businessId);
        $decoded = $subscription?->entitlements ? json_decode($subscription->entitlements, true) : [];
        $decoded = is_array($decoded) ? $decoded : [];

        return [
            'limits' => is_array($decoded['limits'] ?? null) ? $decoded['limits'] : [],
            'features' => is_array($decoded['features'] ?? null) ? $decoded['features'] : [],
        ];
    }

    public function assertCanCreate(int $businessId, string $resource): void
    {
        $subscription = $this->subscription($businessId);
        if (! $subscription || $subscription->status === 'pending_provider') {
            return;
        }
        if (! in_array($subscription->status, ['active', 'trialing'], true)) {
            throw new DomainException('This subscription needs attention. Existing business data remains available, but new resources are paused.');
        }

        $key = match ($resource) {
            'staff' => 'staff',
            'product' => 'products',
            'order' => 'orders_per_month',
            'channel' => 'channels',
            default => throw new DomainException('Unknown subscription resource.'),
        };
        $limit = (int) ($this->entitlements($businessId)['limits'][$key] ?? 0);
        if ($limit <= 0) {
            return;
        }

        $usage = match ($resource) {
            'staff' => $this->staffUsage($businessId),
            'product' => DB::table('products')->where('business_id', $businessId)->where('status', 'active')->count(),
            'order' => $this->monthlyOrderUsage($businessId),
            'channel' => DB::table('integration_connections')->where('business_id', $businessId)->where('status', 'connected')->count(),
        };
        if ($usage >= $limit) {
            throw new DomainException("Your plan limit for {$key} has been reached. Review your plan before adding more.");
        }
    }

    private function staffUsage(int $businessId): int
    {
        $active = DB::table('business_users')->where('business_id', $businessId)->where('is_active', true)->where('role', '!=', 'owner')->count();
        $pending = DB::table('staff_invitations')->where('business_id', $businessId)->whereNull('accepted_at')->where('expires_at', '>', now())->count();

        return $active + $pending;
    }

    private function monthlyOrderUsage(int $businessId): int
    {
        $timezone = DB::table('businesses')->where('id', $businessId)->value('timezone') ?: config('app.timezone');

        return DB::table('orders')->where('business_id', $businessId)
            ->whereBetween('order_date', [now($timezone)->startOfMonth()->toDateString(), now($timezone)->endOfMonth()->toDateString()])
            ->count();
    }
}
