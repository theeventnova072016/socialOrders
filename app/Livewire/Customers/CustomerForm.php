<?php

namespace App\Livewire\Customers;

use App\Exceptions\DomainException;
use App\Exceptions\DuplicateCustomerException;
use App\Models\Customer;
use App\Services\CustomerService;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class CustomerForm extends Component
{
    public ?Customer $customer = null;

    public string $name = '';

    public string $phone = '';

    public string $whatsapp_number = '';

    public string $email = '';

    public string $city = '';

    public string $address = '';

    public string $notes = '';

    public ?int $duplicateCustomerId = null;

    public function mount(?Customer $customer = null): void
    {
        $this->customer = $customer;

        if ($customer) {
            Gate::authorize('update', $customer);
            $this->name = $customer->name;
            $this->phone = $customer->phone;
            $this->whatsapp_number = $customer->whatsapp_number ?? '';
            $this->email = $customer->email ?? '';
            $this->city = $customer->city;
            $this->address = $customer->address;
            $this->notes = $customer->notes ?? '';
        } else {
            Gate::authorize('create', Customer::class);
        }
    }

    public function save(CustomerService $customers): void
    {
        $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:30'],
            'whatsapp_number' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'city' => ['required', 'string', 'max:100'],
            'address' => ['required', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);

        try {
            $customer = $customers->save([
                'name' => $this->name,
                'phone' => $this->phone,
                'whatsapp_number' => $this->whatsapp_number,
                'email' => $this->email,
                'city' => $this->city,
                'address' => $this->address,
                'notes' => $this->notes,
            ], $this->customer);
        } catch (DuplicateCustomerException $exception) {
            $this->duplicateCustomerId = $exception->customer->id;
            $this->addError('phone', $exception->getMessage());

            return;
        } catch (DomainException $exception) {
            $this->addError('phone', $exception->getMessage());

            return;
        }

        $this->redirectRoute('customers.show', $customer, navigate: true);
    }

    public function render(): View
    {
        return view('livewire.customers.customer-form');
    }
}
