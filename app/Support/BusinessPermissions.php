<?php

namespace App\Support;

use App\Models\User;

class BusinessPermissions
{
    private const PERMISSIONS = [
        'owner' => ['*'],
        'manager' => ['customers.*', 'products.*', 'orders.*', 'shipments.*', 'returns.*', 'inventory.*', 'inbox.*', 'reports.view', 'reports.export'],
        'order_manager' => ['customers.view', 'customers.create', 'customers.update', 'orders.*', 'inbox.view', 'inbox.manage'],
        'inventory_manager' => ['products.*', 'inventory.*'],
        'viewer' => ['customers.view', 'products.view', 'orders.view', 'inventory.view'],
    ];

    public function role(User $user, ?int $businessId = null): ?string
    {
        $businessId ??= app(CurrentBusiness::class)->id();
        if (! $businessId) {
            return null;
        }
        $membership = $user->businesses()->whereKey($businessId)->first();
        if ($membership && (int) $membership->owner_id === (int) $user->id) {
            return 'owner';
        }

        return $membership && (bool) $membership->pivot->is_active ? $membership->pivot->role : null;
    }

    public function allows(User $user, string $permission, ?int $businessId = null): bool
    {
        $role = $this->role($user, $businessId);
        if ($role === null) {
            return false;
        }
        if ($role === 'owner') {
            return true;
        }
        if ($permission === 'reports.export' && $role !== 'manager') {
            return false;
        }
        if (str_starts_with($permission, 'payments.') || str_starts_with($permission, 'settlements.') || str_starts_with($permission, 'settings.')) {
            return false;
        }
        foreach (self::PERMISSIONS[$role] ?? [] as $pattern) {
            if ($pattern === $permission || (str_ends_with($pattern, '.*') && str_starts_with($permission, substr($pattern, 0, -1)))) {
                return true;
            }
        }

        return false;
    }
}
