<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\Customer;
use App\Models\ProductVariant;
use App\Support\PhoneNormalizer;
use Illuminate\Support\Str;

class MessageExtractionService
{
    public function __construct(private OrderExtractionProvider $provider, private PhoneNormalizer $phones) {}

    /**
     * @return array<string, mixed>
     */
    public function extract(string $message): array
    {
        $draft = $this->provider->extract($message);
        $customerId = null;
        if ($draft['phone']) {
            try {
                $normalizedPhone = $this->phones->normalize($draft['phone']);
                $customerId = Customer::query()->where('normalized_phone', $normalizedPhone)->value('id');
            } catch (DomainException) {
                $customerId = null;
            }
        }

        $variants = ProductVariant::query()
            ->with('product')
            ->where('status', 'active')
            ->whereHas('product', fn ($query) => $query->where('status', 'active'))
            ->get();
        $items = array_map(function (array $item) use ($variants): array {
            $needle = $this->normalizeText($item['product']);
            $productMatches = $variants->filter(fn (ProductVariant $variant): bool =>
                $this->normalizeText($variant->product->name) === $needle
                || ($variant->sku && $this->normalizeText($variant->sku) === $needle)
            );
            $matchingVariants = $productMatches
                ->when($item['size'] ?? null, fn ($matches) => $matches->where('size', $item['size']))
                ->when($item['color'] ?? null, fn ($matches) => $matches->where('color', $item['color']));
            $matchedVariant = $matchingVariants->count() === 1 ? $matchingVariants->first() : null;
            $status = $matchedVariant ? 'matched' : ($productMatches->isNotEmpty() ? 'ambiguous' : 'needs_review');

            return $item + [
                'matched_product_id' => $productMatches->first()?->product_id,
                'matched_variant_id' => $matchedVariant?->id,
                'confidence' => $matchedVariant ? 0.95 : ($productMatches->isNotEmpty() ? 0.45 : 0.0),
                'status' => $status,
            ];
        }, $draft['items']);

        return [
            ...$draft,
            'provider' => $this->provider instanceof WhatsAppOrderExtractor ? 'rule_based_fallback' : 'configured_provider',
            'customer_id' => $customerId,
            'fields' => [
                'name' => $this->field($draft['name'], 0.75),
                'phone' => $this->field($draft['phone'], 0.95),
                'address' => $this->field($draft['address'], 0.75),
                'city' => $this->field($draft['city'], 0.80),
            ],
            'items' => $items,
            'requires_review' => true,
        ];
    }

    private function field(?string $value, float $confidence): array
    {
        $value = $value !== '' ? $value : null;

        return ['value' => $value, 'confidence' => $value ? $confidence : 0.0, 'status' => $value ? 'extracted' : 'missing'];
    }

    private function normalizeText(string $value): string
    {
        return Str::of($value)->lower()->replaceMatches('/[^a-z0-9]+/', ' ')->trim()->toString();
    }
}
