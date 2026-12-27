<?php

namespace Tests;

use App\Models\Business;
use App\Models\User;
use App\Support\CurrentBusiness;

trait CreatesMerchant
{
    /**
     * @return array{0: User, 1: Business}
     */
    protected function createMerchant(array $business = []): array
    {
        $user = User::factory()->create();
        $record = Business::factory()->create(array_merge([
            'owner_id' => $user->id,
            'name' => 'Test Boutique',
        ], $business));
        $record->members()->attach($user->id, ['role' => 'owner']);

        return [$user, $record];
    }

    protected function actAsMerchant(?Business $business = null): User
    {
        [$user, $record] = $business ? [User::find($business->owner_id), $business] : $this->createMerchant();
        app(CurrentBusiness::class)->set($record);
        $this->actingAs($user);

        return $user;
    }
}
