<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\MessageExtractionService;
use App\Support\CurrentBusiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\CreatesMerchant;
use Tests\TestCase;

class MessageExtractionTest extends TestCase
{
    use CreatesMerchant, RefreshDatabase;

    public function test_rule_based_fallback_matches_only_an_exact_current_catalogue_variant_and_existing_customer(): void
    {
        [, $business] = $this->createMerchant();
        app(CurrentBusiness::class)->set($business);
        $customer = Customer::create(['business_id' => $business->id, 'name' => 'Ali Ahmed', 'phone' => '03001234567', 'normalized_phone' => '923001234567', 'city' => 'Lahore', 'address' => 'Model Town']);
        $product = Product::create(['business_id' => $business->id, 'name' => 'Test Product', 'sku' => 'TP-1', 'base_price' => '100.00', 'status' => 'active']);
        $variant = ProductVariant::create(['business_id' => $business->id, 'product_id' => $product->id, 'sku' => 'TP-1-M', 'size' => 'M', 'color' => 'Black', 'stock_quantity' => 4, 'status' => 'active']);

        $draft = app(MessageExtractionService::class)->extract('Name: Ali Ahmed. Mobile: 03001234567. Address: Model Town, Lahore. 2 Test Product size M.');

        $this->assertSame('rule_based_fallback', $draft['provider']);
        $this->assertSame($customer->id, $draft['customer_id']);
        $this->assertSame($variant->id, $draft['items'][0]['matched_variant_id']);
        $this->assertSame('matched', $draft['items'][0]['status']);
        $this->assertTrue($draft['requires_review']);
    }

    public function test_unmatched_products_remain_unmatched_instead_of_being_invented(): void
    {
        [, $business] = $this->createMerchant();
        app(CurrentBusiness::class)->set($business);

        $draft = app(MessageExtractionService::class)->extract('Name: Ali Ahmed. Mobile: 03001234567. Address: Lahore. 2 Unknown Jacket size M.');

        $this->assertNull($draft['items'][0]['matched_variant_id']);
        $this->assertSame('needs_review', $draft['items'][0]['status']);
        $this->assertSame(0.0, $draft['items'][0]['confidence']);
    }
}
