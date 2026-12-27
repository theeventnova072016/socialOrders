<?php

namespace App\Policies;

class OrderPolicy extends TenantPolicy
{
    protected string $resource = 'orders';
}
