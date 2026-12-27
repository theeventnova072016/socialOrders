<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\Business;
use App\Models\User;
use App\Support\CurrentBusiness;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class StaffInvitationService
{
    private const ROLES = ['manager', 'order_manager', 'inventory_manager', 'viewer'];

    public function invite(string $email, string $role, User $actor): string
    {
        $business = app(CurrentBusiness::class)->require();
        $this->assertOwner($business, $actor);
        app(PlanEntitlementService::class)->assertCanCreate($business->id, 'staff');
        if (! in_array($role, self::ROLES, true)) {
            throw new DomainException('Choose a supported staff role.');
        }
        if ($business->members()->where('users.email', $email)->exists()) {
            throw new DomainException('This user already belongs to the business.');
        }
        if (DB::table('staff_invitations')->where('business_id', $business->id)->where('email', $email)->whereNull('accepted_at')->where('expires_at', '>', now())->exists()) {
            throw new DomainException('An active invitation already exists for this email.');
        }
        $token = Str::random(64);
        DB::table('staff_invitations')->insert([
            'business_id' => $business->id, 'email' => $email, 'role' => $role,
            'token_hash' => hash('sha256', $token), 'invited_by' => $actor->id,
            'expires_at' => now()->addDays(7), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->audit($business->id, $actor->id, 'staff.invited', ['email' => $email, 'role' => $role]);

        return $token;
    }

    public function accept(string $token, User $user): Business
    {
        return DB::transaction(function () use ($token, $user) {
            $invite = DB::table('staff_invitations')->where('token_hash', hash('sha256', $token))->lockForUpdate()->first();
            if (! $invite || $invite->accepted_at || now()->greaterThan($invite->expires_at)) {
                throw new DomainException('This invitation is invalid, expired, or already used.');
            }
            if (mb_strtolower($user->email) !== mb_strtolower($invite->email)) {
                throw new DomainException('Sign in with the email address this invitation was sent to.');
            }
            $business = Business::query()->findOrFail($invite->business_id);
            $business->members()->syncWithoutDetaching([$user->id => ['role' => $invite->role, 'is_active' => true]]);
            DB::table('staff_invitations')->where('id', $invite->id)->update(['accepted_at' => now(), 'updated_at' => now()]);
            $this->audit($business->id, $user->id, 'staff.invitation_accepted', ['role' => $invite->role]);

            return $business;
        });
    }

    public function changeRole(User $member, string $role, User $actor): void
    {
        $business = app(CurrentBusiness::class)->require();
        $this->assertOwner($business, $actor);
        if ($member->id === $business->owner_id || ! in_array($role, self::ROLES, true)) {
            throw new DomainException('The owner role is protected and cannot be assigned here.');
        }
        $membership = $business->members()->whereKey($member->id)->firstOrFail();
        $business->members()->updateExistingPivot($member->id, ['role' => $role]);
        $this->audit($business->id, $actor->id, 'staff.role_changed', ['member_id' => $member->id, 'previous_role' => $membership->pivot->role, 'role' => $role]);
    }

    public function setActive(User $member, bool $active, User $actor): void
    {
        $business = app(CurrentBusiness::class)->require();
        $this->assertOwner($business, $actor);
        if ($member->id === $business->owner_id) {
            throw new DomainException('The business owner cannot be deactivated.');
        }
        $membership = $business->members()->whereKey($member->id)->firstOrFail();
        $business->members()->updateExistingPivot($member->id, ['is_active' => $active]);
        $this->audit($business->id, $actor->id, $active ? 'staff.activated' : 'staff.deactivated', ['member_id' => $member->id, 'role' => $membership->pivot->role]);
    }

    private function assertOwner(Business $business, User $actor): void
    {
        if ((int) $business->owner_id !== (int) $actor->id) {
            abort(403);
        }
    }

    private function audit(int $businessId, int $actorId, string $action, array $metadata): void
    {
        DB::table('business_activity_logs')->insert(['business_id' => $businessId, 'user_id' => $actorId, 'action' => $action, 'metadata' => json_encode($metadata), 'created_at' => now()]);
    }
}
