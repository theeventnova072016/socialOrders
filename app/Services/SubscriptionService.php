<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\User;
use App\Support\CurrentBusiness;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SubscriptionService
{
    public function grantTrial(int $businessId, int $planId, int $days, User $platformAdmin): void
    {
        abort_unless(DB::table('platform_admins')->where('user_id', $platformAdmin->id)->exists(), 403);
        if ($days < 1 || $days > 90) {
            throw new DomainException('Trial length must be between 1 and 90 days.');
        }

        DB::transaction(function () use ($businessId, $planId, $days, $platformAdmin): void {
            $business = DB::table('businesses')->where('id', $businessId)->lockForUpdate()->first();
            $plan = DB::table('subscription_plans')->where('id', $planId)->where('is_active', true)->lockForUpdate()->first();
            if (! $business || ! $plan) {
                throw new DomainException('Choose an existing business and an active plan.');
            }
            $current = DB::table('business_subscriptions')->where('business_id', $businessId)->lockForUpdate()->first();
            $endsAt = now()->addDays($days);
            $values = [
                'subscription_plan_id' => $planId, 'status' => 'trialing', 'billing_period' => 'monthly',
                'provider' => null, 'provider_reference' => null, 'current_period_ends_at' => $endsAt,
                'updated_at' => now(),
            ];
            if ($current) {
                DB::table('business_subscriptions')->where('id', $current->id)->update($values);
                $subscriptionId = (int) $current->id;
            } else {
                $subscriptionId = DB::table('business_subscriptions')->insertGetId($values + ['business_id' => $businessId, 'created_at' => now()]);
            }
            $eventId = DB::table('business_subscription_events')->insertGetId([
                'business_id' => $businessId, 'business_subscription_id' => $subscriptionId,
                'event_type' => 'trial_granted', 'previous_plan_id' => $current?->subscription_plan_id,
                'requested_plan_id' => $planId, 'billing_period' => 'monthly', 'status' => 'trialing',
                'actor_id' => $platformAdmin->id, 'idempotency_key' => (string) Str::uuid(),
                'safe_metadata' => json_encode(['trial_days' => $days]), 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('platform_admin_activity_logs')->insert([
                'user_id' => $platformAdmin->id, 'action' => 'subscription.trial_granted',
                'subject_type' => 'business_subscription_event', 'subject_id' => $eventId,
                'safe_metadata' => json_encode(['business_id' => $businessId, 'plan_id' => $planId, 'trial_days' => $days]), 'created_at' => now(),
            ]);
        }, 3);
    }

    public function requestPlan(int $planId, string $billingPeriod, string $idempotencyKey, User $actor): int
    {
        $business = app(CurrentBusiness::class)->require();
        if ((int) $business->owner_id !== (int) $actor->id) {
            abort(403);
        }
        if (! in_array($billingPeriod, ['monthly', 'yearly'], true)) {
            throw new DomainException('Choose a supported billing period.');
        }

        return DB::transaction(function () use ($business, $planId, $billingPeriod, $idempotencyKey, $actor): int {
            $existingEvent = DB::table('business_subscription_events')->where('business_id', $business->id)->where('idempotency_key', $idempotencyKey)->first();
            if ($existingEvent) {
                return (int) $existingEvent->id;
            }
            $plan = DB::table('subscription_plans')->where('id', $planId)->where('is_active', true)->lockForUpdate()->first();
            if (! $plan) {
                throw new DomainException('This subscription plan is unavailable.');
            }
            $price = $billingPeriod === 'yearly' ? (string) $plan->yearly_price : (string) $plan->monthly_price;
            $current = DB::table('business_subscriptions')->where('business_id', $business->id)->lockForUpdate()->first();
            if ($current && (int) $current->subscription_plan_id === $planId && $current->status === 'active' && $current->billing_period === $billingPeriod) {
                throw new DomainException('This plan is already active for the selected billing period.');
            }

            if (Money::compare($price, '0.00') === 0) {
                $subscriptionValues = [
                    'subscription_plan_id' => $planId, 'status' => 'active', 'billing_period' => $billingPeriod,
                    'provider' => null, 'provider_reference' => null, 'current_period_ends_at' => null, 'updated_at' => now(),
                ];
                if ($current) {
                    DB::table('business_subscriptions')->where('id', $current->id)->update($subscriptionValues);
                    $subscriptionId = (int) $current->id;
                } else {
                    $subscriptionId = DB::table('business_subscriptions')->insertGetId($subscriptionValues + ['business_id' => $business->id, 'created_at' => now()]);
                }
                $eventType = 'free_plan_activated';
                $eventStatus = 'active';
            } else {
                if (! $current) {
                    $subscriptionId = DB::table('business_subscriptions')->insertGetId([
                        'business_id' => $business->id, 'subscription_plan_id' => $planId,
                        'status' => 'pending_provider', 'billing_period' => $billingPeriod,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                } else {
                    $subscriptionId = (int) $current->id;
                }
                $eventType = 'paid_plan_requested';
                $eventStatus = 'pending_provider';
            }

            $eventId = DB::table('business_subscription_events')->insertGetId([
                'business_id' => $business->id, 'business_subscription_id' => $subscriptionId,
                'event_type' => $eventType, 'previous_plan_id' => $current?->subscription_plan_id,
                'requested_plan_id' => $planId, 'billing_period' => $billingPeriod,
                'status' => $eventStatus, 'actor_id' => $actor->id, 'idempotency_key' => $idempotencyKey,
                'safe_metadata' => json_encode(['provider_payment_required' => $eventStatus === 'pending_provider']),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('business_activity_logs')->insert([
                'business_id' => $business->id, 'user_id' => $actor->id,
                'action' => $eventType, 'subject_type' => 'business_subscription_event',
                'subject_id' => $eventId, 'created_at' => now(),
            ]);

            return $eventId;
        }, 3);
    }
}
