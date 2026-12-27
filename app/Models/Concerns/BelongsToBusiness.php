<?php

namespace App\Models\Concerns;

use App\Support\CurrentBusiness;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

trait BelongsToBusiness
{
    public static function bootBelongsToBusiness(): void
    {
        static::addGlobalScope('business', function (Builder $builder): void {
            $businessId = app(CurrentBusiness::class)->id();

            if ($businessId !== null) {
                $builder->where($builder->getModel()->qualifyColumn('business_id'), $businessId);
            } else {
                $builder->whereRaw('1 = 0');
            }
        });

        static::creating(function (Model $model): void {
            if (! $model->getAttribute('business_id')) {
                $businessId = app(CurrentBusiness::class)->id();

                if ($businessId !== null) {
                    $model->setAttribute('business_id', $businessId);
                }
            }
        });
    }

    public function resolveRouteBinding($value, $field = null)
    {
        $businessId = app(CurrentBusiness::class)->id();

        if ($businessId === null) {
            return null;
        }

        return $this->where($field ?? $this->getRouteKeyName(), $value)
            ->where($this->qualifyColumn('business_id'), $businessId)
            ->first();
    }
}
