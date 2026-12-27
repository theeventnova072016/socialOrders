<?php

namespace App\Livewire\Customers;

use App\Exceptions\DomainException;
use App\Models\Customer;
use App\Services\CustomerService;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class CustomerIndex extends Component
{
    use WithPagination;

    public string $search = '';

    public string $city = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedCity(): void
    {
        $this->resetPage();
    }

    public function delete(int $customerId, CustomerService $customers): void
    {
        $customer = Customer::query()->findOrFail($customerId);
        Gate::authorize('delete', $customer);

        try {
            $customers->delete($customer);
            session()->flash('status', 'Customer deleted.');
        } catch (DomainException $exception) {
            session()->flash('error', $exception->getMessage());
        }
    }

    public function render(): View
    {
        $customers = Customer::query()
            ->withCount('orders')
            ->when($this->search !== '', function ($query): void {
                $query->where(function ($search): void {
                    $search->where('name', 'like', '%'.trim($this->search).'%')
                        ->orWhere('phone', 'like', '%'.trim($this->search).'%');

                    $digits = preg_replace('/\D+/', '', $this->search) ?? '';

                    if ($digits !== '') {
                        $search->orWhere('normalized_phone', 'like', '%'.$digits.'%');
                    }
                });
            })
            ->when($this->city !== '', fn ($query) => $query->where('city', $this->city))
            ->orderBy('name')
            ->paginate(15);

        $cities = Customer::query()->select('city')->distinct()->orderBy('city')->pluck('city');

        return view('livewire.customers.customer-index', compact('customers', 'cities'));
    }
}
