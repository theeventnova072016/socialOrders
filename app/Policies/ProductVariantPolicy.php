<?php

namespace App\Policies;

class ProductVariantPolicy extends TenantPolicy
{
    protected string $resource = 'products';
}
