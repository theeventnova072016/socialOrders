<?php

namespace App\Exceptions;

use App\Models\Customer;

class DuplicateCustomerException extends DomainException
{
    public function __construct(public readonly Customer $customer)
    {
        parent::__construct('A customer with this phone number already exists in your business.');
    }
}
