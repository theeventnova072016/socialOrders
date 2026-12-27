<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\BusinessPermissions;
use App\Support\CurrentBusiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\CreatesMerchant;
use Tests\TestCase;

class BusinessPermissionsTest extends TestCase
{
    use CreatesMerchant, RefreshDatabase;

    public function test_viewer_is_read_only_and_cannot_access_financial_operations(): void
    {
        [, $business] = $this->createMerchant();
        $viewer = User::factory()->create();
        $business->members()->attach($viewer->id, ['role' => 'viewer', 'is_active' => true]);
        app(CurrentBusiness::class)->set($business);
        $permissions = app(BusinessPermissions::class);

        $this->assertTrue($permissions->allows($viewer, 'orders.view'));
        $this->assertFalse($permissions->allows($viewer, 'orders.update'));
        $this->assertFalse($permissions->allows($viewer, 'payments.record'));
    }

    public function test_deactivated_staff_loses_business_permissions_but_owner_retains_access(): void
    {
        [$owner, $business] = $this->createMerchant();
        $staff = User::factory()->create();
        $business->members()->attach($staff->id, ['role' => 'manager', 'is_active' => false]);
        app(CurrentBusiness::class)->set($business);
        $permissions = app(BusinessPermissions::class);

        $this->assertFalse($permissions->allows($staff, 'orders.view'));
        $this->assertTrue($permissions->allows($owner, 'settings.update'));
    }

    public function test_api_integration_status_is_business_scoped_and_never_enables_unverified_live_actions(): void
    {
        [$owner] = $this->createMerchant();
        [, $otherBusiness] = $this->createMerchant(['name' => 'Other Boutique']);
        DB::table('integration_connections')->insert([
            'business_id' => $otherBusiness->id,
            'provider' => 'whatsapp_cloud_api',
            'category' => 'messaging',
            'status' => 'connected',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Sanctum::actingAs($owner);

        $integrations = $this->getJson('/api/v1/integrations')->assertOk()->json('data');
        $whatsapp = collect($integrations)->firstWhere('provider', 'whatsapp_cloud_api');

        $this->assertCount(6, $integrations);
        $this->assertSame('not_configured', $whatsapp['status']);
        $this->assertFalse($whatsapp['live_actions_enabled']);
    }
}
