<?php

namespace App\Livewire\Products;

use App\Models\Product;
use App\Services\ProductService;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class ProductIndex extends Component
{
    use WithPagination;

    public string $search = '';

    public string $status = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function deactivate(int $productId, ProductService $products): void
    {
        $product = Product::query()->findOrFail($productId);
        Gate::authorize('delete', $product);
        $products->delete($product);
        session()->flash('status', 'Product deactivated or removed when unused.');
    }

    public function render(): View
    {
        $products = Product::query()
            ->with('variants')
            ->when($this->search !== '', fn ($query) => $query->where(function ($search): void {
                $search->where('name', 'like', '%'.trim($this->search).'%')
                    ->orWhere('sku', 'like', '%'.trim($this->search).'%');
            }))
            ->when($this->status !== '', fn ($query) => $query->where('status', $this->status))
            ->orderBy('name')
            ->paginate(12);

        return view('livewire.products.product-index', compact('products'));
    }
}
