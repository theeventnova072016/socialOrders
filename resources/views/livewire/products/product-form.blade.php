<div class="mx-auto max-w-4xl space-y-6">
    <div><a href="{{ route('products.index') }}" wire:navigate class="text-sm font-medium text-indigo-700 hover:underline">← Products</a><h1 class="mt-3 text-2xl font-semibold tracking-tight">{{ $product ? 'Edit product' : 'Add product' }}</h1><p class="mt-1 text-sm text-slate-500">Set a base selling price and add each size/color combination with its own stock.</p></div>
    <form wire:submit="save" class="space-y-7 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-7">
        <section class="space-y-4"><h2 class="font-semibold">Product details</h2><div class="grid gap-4 sm:grid-cols-2">
            <label class="grid gap-1.5 text-sm font-medium">Product name<input wire:model="name" class="rounded-lg border-slate-300"><x-input-error :messages="$errors->get('name')" /></label>
            <label class="grid gap-1.5 text-sm font-medium">Product SKU<input wire:model="sku" class="rounded-lg border-slate-300"><x-input-error :messages="$errors->get('sku')" /></label>
            <label class="grid gap-1.5 text-sm font-medium">Base selling price (PKR)<input wire:model="base_price" inputmode="decimal" class="rounded-lg border-slate-300"><x-input-error :messages="$errors->get('base_price')" /></label>
            <label class="grid gap-1.5 text-sm font-medium">Cost price (optional)<input wire:model="cost_price" inputmode="decimal" class="rounded-lg border-slate-300"><x-input-error :messages="$errors->get('cost_price')" /></label>
            <label class="grid gap-1.5 text-sm font-medium">Category<input wire:model="category" class="rounded-lg border-slate-300"></label>
            <label class="grid gap-1.5 text-sm font-medium">Status<select wire:model="status" class="rounded-lg border-slate-300"><option value="active">Active</option><option value="inactive">Inactive</option></select></label>
            <label class="grid gap-1.5 text-sm font-medium sm:col-span-2">Description<textarea wire:model="description" rows="3" class="rounded-lg border-slate-300"></textarea></label>
            <label class="grid gap-1.5 text-sm font-medium sm:col-span-2">Product image<input wire:model="image" type="file" accept="image/jpeg,image/png,image/webp" class="rounded-lg border border-slate-300 file:mr-3 file:border-0 file:bg-slate-100 file:px-3 file:py-2"><span class="text-xs font-normal text-slate-500">JPG, PNG, or WebP, up to 4 MB.</span><x-input-error :messages="$errors->get('image')" /></label>
        </div></section>
        <section class="space-y-4 border-t border-slate-100 pt-6"><div class="flex flex-wrap items-center justify-between gap-3"><div><h2 class="font-semibold">Variants and stock</h2><p class="mt-1 text-xs text-slate-500">Each size/color pair is independently identified.</p></div><button type="button" wire:click="addVariant" class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-700">Add variant</button></div>
            @foreach ($variants as $index => $variant)
                <div wire:key="variant-{{ $index }}" class="grid gap-3 rounded-xl border border-slate-200 bg-slate-50 p-4 sm:grid-cols-2 xl:grid-cols-4">
                    <label class="grid gap-1 text-xs font-semibold text-slate-600">Size<input wire:model="variants.{{ $index }}.size" placeholder="M" class="rounded-lg border-slate-300 bg-white text-sm"><x-input-error :messages="$errors->get('variants.'.$index.'.size')" /></label>
                    <label class="grid gap-1 text-xs font-semibold text-slate-600">Color<input wire:model="variants.{{ $index }}.color" placeholder="Black" class="rounded-lg border-slate-300 bg-white text-sm"><x-input-error :messages="$errors->get('variants.'.$index.'.color')" /></label>
                    <label class="grid gap-1 text-xs font-semibold text-slate-600">Variant SKU<input wire:model="variants.{{ $index }}.sku" class="rounded-lg border-slate-300 bg-white text-sm"></label>
                    <label class="grid gap-1 text-xs font-semibold text-slate-600">Price override<input wire:model="variants.{{ $index }}.price" inputmode="decimal" placeholder="Uses base price" class="rounded-lg border-slate-300 bg-white text-sm"></label>
                    <label class="grid gap-1 text-xs font-semibold text-slate-600">Stock quantity<input wire:model="variants.{{ $index }}.stock_quantity" type="number" min="0" class="rounded-lg border-slate-300 bg-white text-sm"></label>
                    <label class="grid gap-1 text-xs font-semibold text-slate-600">Status<select wire:model="variants.{{ $index }}.status" class="rounded-lg border-slate-300 bg-white text-sm"><option value="active">Active</option><option value="inactive">Inactive</option></select></label>
                    <div class="flex items-end sm:col-span-2 xl:justify-end"><button type="button" wire:click="removeVariant({{ $index }})" class="rounded-lg px-3 py-2 text-sm font-medium text-rose-700 hover:bg-rose-50">Remove variant</button></div>
                </div>
            @endforeach
            <x-input-error :messages="$errors->get('variants')" />
        </section>
        <div class="flex flex-col-reverse justify-end gap-3 border-t border-slate-100 pt-5 sm:flex-row"><a href="{{ route('products.index') }}" wire:navigate class="rounded-lg border border-slate-300 px-4 py-2.5 text-center text-sm font-semibold text-slate-700">Cancel</a><button wire:loading.attr="disabled" class="rounded-lg bg-indigo-600 px-5 py-2.5 text-sm font-semibold text-white disabled:opacity-60"><span wire:loading.remove>Save product</span><span wire:loading>Saving…</span></button></div>
    </form>
</div>
