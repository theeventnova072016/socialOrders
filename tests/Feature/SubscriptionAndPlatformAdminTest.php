<?php

namespace Tests\Feature;

use App\Exceptions\DomainException;
use App\Models\Product;
use App\Services\PlanEntitlementService;
use App\Services\SubscriptionService;
use App\Support\CurrentBusiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\CreatesMerchant;
use Tests\TestCase;

class SubscriptionAndPlatformAdminTest extends TestCase
{
    use CreatesMerchant, RefreshDatabase;

    public function test_free_plan_can_activate_and_paid_plan_waits_for_a_real_payment_provider(): void
    {
        [$owner, $business] = $this->createMerchant();
        app(CurrentBusiness::class)->set($business);
        $freePlanId = DB::table('subscription_plans')->insertGetId([
            'name' => 'Free', 'monthly_price' => '0.00', 'yearly_price' => '0.00',
            'entitlements' => json_encode(['limits' => ['products' => 10]]), 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $paidPlanId = DB::table('subscription_plans')->insertGetId([
            'name' => 'Pro', 'monthly_price' => '1000.00', 'yearly_price' => '10000.00',
            'entitlements' => json_encode(['limits' => ['products' => 100]]), 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $service = app(SubscriptionService::class);
        $service->requestPlan($freePlanId, 'monthly', 'free-request-test', $owner);
        $this->assertDatabaseHas('business_subscriptions', ['business_id' => $business->id, 'subscription_plan_id' => $freePlanId, 'status' => 'active']);

        $service->requestPlan($paidPlanId, 'monthly', 'paid-request-test', $owner);

        $this->assertDatabaseHas('business_subscriptions', ['business_id' => $business->id, 'subscription_plan_id' => $freePlanId, 'status' => 'active']);
        $this->assertDatabaseHas('business_subscription_events', ['business_id' => $business->id, 'requested_plan_id' => $paidPlanId, 'status' => 'pending_provider']);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_active_plan_limits_are_enforced_by_the_server_without_deleting_existing_data(): void
    {
        [$owner, $business] = $this->createMerchant();
        app(CurrentBusiness::class)->set($business);
        $planId = DB::table('subscription_plans')->insertGetId([
            'name' => 'One product', 'monthly_price' => '0.00', 'yearly_price' => '0.00',
            'entitlements' => json_encode(['limits' => ['products' => 1]]), 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('business_subscriptions')->insert([
            'business_id' => $business->id, 'subscription_plan_id' => $planId, 'status' => 'active',
            'billing_period' => 'monthly', 'created_at' => now(), 'updated_at' => now(),
        ]);
        Product::create(['business_id' => $business->id, 'name' => 'Existing', 'sku' => 'EXISTING', 'base_price' => '10.00', 'status' => 'active']);

        try {
            app(PlanEntitlementService::class)->assertCanCreate($business->id, 'product');
            $this->fail('The active product limit was not enforced.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('plan limit', $exception->getMessage());
        }
        $this->assertDatabaseHas('products', ['business_id' => $business->id, 'sku' => 'EXISTING']);
    }

    public function test_platform_routes_require_the_explicit_allowlist_and_admin_command_adds_only_existing_users(): void
    {
        [$merchant] = $this->createMerchant();
        $this->actingAs($merchant)->get('/platform')->assertForbidden();
        $this->artisan('platform:admin:add', ['email' => $merchant->email])->assertExitCode(0);
        $this->assertDatabaseHas('platform_admins', ['user_id' => $merchant->id]);
        $this->actingAs($merchant)->get('/platform')->assertOk();
        $this->actingAs($merchant)->get('/platform/plans')->assertOk();
    }

    public function test_suspended_business_is_blocked_from_merchant_routes(): void
    {
        [$owner, $business] = $this->createMerchant();
        DB::table('businesses')->where('id', $business->id)->update([
            'is_suspended' => true, 'suspension_reason' => 'Test suspension', 'suspended_at' => now(),
        ]);

        $this->actingAs($owner)->get('/dashboard')->assertForbidden();
    }

    public function test_platform_admin_can_grant_an_audited_trial_without_recording_a_payment(): void
    {
        [$owner, $business] = $this->createMerchant();
        DB::table('platform_admins')->insert(['user_id' => $owner->id, 'created_at' => now()]);
        $planId = DB::table('subscription_plans')->insertGetId([
            'name' => 'Trial plan', 'monthly_price' => '100.00', 'yearly_price' => '1000.00',
            'entitlements' => json_encode(['limits' => ['products' => 5]]), 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        app(SubscriptionService::class)->grantTrial($business->id, $planId, 14, $owner);

        $this->assertDatabaseHas('business_subscriptions', ['business_id' => $business->id, 'subscription_plan_id' => $planId, 'status' => 'trialing']);
        $this->assertDatabaseHas('business_subscription_events', ['business_id' => $business->id, 'event_type' => 'trial_granted', 'status' => 'trialing']);
        $this->assertDatabaseHas('platform_admin_activity_logs', ['action' => 'subscription.trial_granted']);
        $this->assertDatabaseCount('payments', 0);
    }
}
