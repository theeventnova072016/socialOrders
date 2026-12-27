<?php

namespace App\Livewire\Products;

use App\Exceptions\DomainException;
use App\Models\Product;
use App\Services\ProductService;
use App\Support\CurrentBusiness;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('layouts.app')]
class ProductForm extends Component
{
    use WithFileUploads;

    public ?Product $product = null;

    public string $name = '';

    public string $sku = '';

    public string $description = '';

    public string $category = '';

    public string $base_price = '';

    public string $cost_price = '';

    public string $status = 'active';

    public $image;

    /** @var array<int, array{id?: int|string|null, sku: string, size: string, color: string, price: string, stock_quantity: int|string, status: string}> */
    public array $variants = [];

    public function mount(?Product $product = null): void
    {
        $this->product = $product;

        if ($product) {
            Gate::authorize('update', $product);
            $this->name = $product->name;
            $this->sku = $product->sku;
            $this->description = $product->description ?? '';
            $this->category = $product->category ?? '';
            $this->base_price = (string) $product->base_price;
            $this->cost_price = $product->cost_price ?? '';
            $this->status = $product->status;
            $this->variants = $product->variants()->get()->map(fn ($variant) => [
                'id' => $variant->id,
                'sku' => $variant->sku ?? '',
                'size' => $variant->size,
                'color' => $variant->color,
                'price' => $variant->price ?? '',
                'stock_quantity' => $variant->stock_quantity,
                'status' => $variant->status,
            ])->all();
        } else {
            Gate::authorize('create', Product::class);
            $this->addVariant();
        }
    }

    public function addVariant(): void
    {
        $this->variants[] = ['sku' => '', 'size' => '', 'color' => '', 'price' => '', 'stock_quantity' => 0, 'status' => 'active'];
    }

    public function removeVariant(int $index): void
    {
        unset($this->variants[$index]);
        $this->variants = array_values($this->variants);
    }

    public function save(ProductService $products): void
    {
        $businessId = app(CurrentBusiness::class)->require()->id;
        $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'sku' => ['required', 'string', 'max:100', Rule::unique('products', 'sku')->where(fn (Builder $query) => $query->where('business_id', $businessId))->ignore($this->product?->id)],
            'description' => ['nullable', 'string', 'max:10000'],
            'category' => ['nullable', 'string', 'max:100'],
            'base_price' => ['required', 'decimal:0,2', 'min:0'],
            'cost_price' => ['nullable', 'decimal:0,2', 'min:0'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'variants' => ['array', 'min:1'],
            'variants.*.size' => ['required', 'string', 'max:50'],
            'variants.*.color' => ['required', 'string', 'max:80'],
            'variants.*.sku' => ['nullable', 'string', 'max:100'],
            'variants.*.price' => ['nullable', 'decimal:0,2', 'min:0'],
            'variants.*.stock_quantity' => ['required', 'integer', 'min:0'],
            'variants.*.status' => ['required', Rule::in(['active', 'inactive'])],
        ]);

        try {
            $product = $products->save([
                'name' => $this->name,
                'sku' => $this->sku,
                'description' => $this->description,
                'category' => $this->category,
                'base_price' => $this->base_price,
                'cost_price' => $this->cost_price,
                'status' => $this->status,
                'variants' => $this->variants,
            ], $this->product, $this->image);
        } catch (DomainException $exception) {
            $this->addError('variants', $exception->getMessage());

            return;
        }

        $this->redirectRoute('products.index', navigate: true);
    }

    public function deleteImage(): void
    {
        if ($this->product?->image) {
            Storage::disk('public')->delete($this->product->image);
            $this->product->update(['image' => null]);
            $this->product->refresh();
        }
    }

    public function render(): View
    {
        return view('livewire.products.product-form');
    }
}
