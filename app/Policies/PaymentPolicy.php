<?php

namespace App\Policies;

class PaymentPolicy extends TenantPolicy
{
    protected string $resource = 'payments';
}
