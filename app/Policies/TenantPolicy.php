<?php

namespace App\Policies;

use App\Models\User;
use App\Support\BusinessPermissions;
use App\Support\CurrentBusiness;
use Illuminate\Database\Eloquent\Model;

class TenantPolicy
{
    protected string $resource = 'reports';

    public function viewAny(User $user): bool
    {
        return app(BusinessPermissions::class)->allows($user, $this->resource.'.view');
    }

    public function view(User $user, Model $model): bool
    {
        return $this->owns($model) && app(BusinessPermissions::class)->allows($user, $this->resource.'.view');
    }

    public function create(User $user): bool
    {
        return app(BusinessPermissions::class)->allows($user, $this->resource.'.create');
    }

    public function update(User $user, Model $model): bool
    {
        return $this->owns($model) && app(BusinessPermissions::class)->allows($user, $this->resource.'.update');
    }

    public function delete(User $user, Model $model): bool
    {
        return $this->owns($model) && app(BusinessPermissions::class)->allows($user, $this->resource.'.delete');
    }

    private function owns(Model $model): bool
    {
        $businessId = app(CurrentBusiness::class)->id();

        return $businessId !== null && (int) $model->getAttribute('business_id') === $businessId;
    }
}
