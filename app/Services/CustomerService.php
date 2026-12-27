<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Exceptions\DuplicateCustomerException;
use App\Models\Customer;
use App\Support\PhoneNormalizer;

class CustomerService
{
    public function __construct(private PhoneNormalizer $phones) {}

    public function save(array $data, ?Customer $customer = null): Customer
    {
        $normalized = $this->phones->normalize($data['phone']);
        $duplicate = Customer::query()
            ->where('normalized_phone', $normalized)
            ->when($customer, fn ($query) => $query->whereKeyNot($customer->id))
            ->first();

        if ($duplicate) {
            throw new DuplicateCustomerException($duplicate);
        }

        $whatsapp = trim((string) ($data['whatsapp_number'] ?? ''));

        $payload = [
            'name' => trim($data['name']),
            'phone' => trim($data['phone']),
            'normalized_phone' => $normalized,
            'whatsapp_number' => $whatsapp !== '' ? $whatsapp : trim($data['phone']),
            'email' => ($data['email'] ?? '') ?: null,
            'city' => trim($data['city']),
            'address' => trim($data['address']),
            'notes' => ($data['notes'] ?? '') ?: null,
        ];

        if ($customer) {
            $customer->update($payload);

            return $customer->refresh();
        }

        return Customer::create($payload);
    }

    public function resolveForOrder(array $data): Customer
    {
        if (! empty($data['customer_id'])) {
            $customer = Customer::query()->find($data['customer_id']);

            if (! $customer) {
                throw new DomainException('Choose a customer from your business.');
            }

            return $customer;
        }

        foreach (['customer_name' => 'name', 'customer_phone' => 'phone', 'customer_city' => 'city', 'customer_address' => 'address'] as $key => $label) {
            if (trim((string) ($data[$key] ?? '')) === '') {
                throw new DomainException('Enter the customer '.str_replace('customer_', '', $key).' or choose an existing customer.');
            }
        }

        return $this->save([
            'name' => $data['customer_name'],
            'phone' => $data['customer_phone'],
            'whatsapp_number' => $data['customer_whatsapp'] ?? null,
            'email' => $data['customer_email'] ?? null,
            'city' => $data['customer_city'],
            'address' => $data['customer_address'],
            'notes' => null,
        ]);
    }

    public function delete(Customer $customer): void
    {
        if ($customer->orders()->exists()) {
            throw new DomainException('This customer has orders and cannot be deleted.');
        }

        $customer->delete();
    }
}
