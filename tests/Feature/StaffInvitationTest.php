<?php

namespace Tests\Feature;

use App\Exceptions\DomainException;
use App\Models\User;
use App\Services\StaffInvitationService;
use App\Support\CurrentBusiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\CreatesMerchant;
use Tests\TestCase;

class StaffInvitationTest extends TestCase
{
    use CreatesMerchant, RefreshDatabase;

    public function test_invitation_is_email_bound_single_use_and_assigns_only_an_allowed_role(): void
    {
        [$owner, $business] = $this->createMerchant();
        app(CurrentBusiness::class)->set($business);
        $service = app(StaffInvitationService::class);
        $token = $service->invite('staff@example.test', 'inventory_manager', $owner);
        $member = User::factory()->create(['email' => 'staff@example.test']);

        $joined = $service->accept($token, $member);
        $this->assertSame($business->id, $joined->id);
        $this->assertSame('inventory_manager', $business->members()->whereKey($member->id)->first()->pivot->role);
        $this->assertTrue((bool) $business->members()->whereKey($member->id)->first()->pivot->is_active);
        $this->expectException(DomainException::class);
        $service->accept($token, $member);
    }

    public function test_invitation_cannot_be_accepted_by_a_different_email(): void
    {
        [$owner, $business] = $this->createMerchant();
        app(CurrentBusiness::class)->set($business);
        $token = app(StaffInvitationService::class)->invite('staff@example.test', 'viewer', $owner);

        $this->expectException(DomainException::class);
        app(StaffInvitationService::class)->accept($token, User::factory()->create(['email' => 'other@example.test']));
    }

    public function test_owner_cannot_be_deactivated_or_replaced_through_staff_controls(): void
    {
        [$owner, $business] = $this->createMerchant();
        app(CurrentBusiness::class)->set($business);
        $service = app(StaffInvitationService::class);

        $this->expectException(DomainException::class);
        $service->setActive($owner, false, $owner);
    }
}
