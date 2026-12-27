<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Exceptions\DomainException;
use App\Exceptions\DuplicateCustomerException;
use App\Livewire\Customers\CustomerForm;
use App\Livewire\Orders\OrderForm;
use App\Livewire\Orders\OrderFromMessage;
use App\Livewire\Products\ProductForm;
use App\Models\Customer;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Services\CustomerService;
use App\Services\DashboardService;
use App\Services\OrderService;
use App\Services\PaymentService;
use App\Services\ProductService;
use App\Services\WhatsAppOrderExtractor;
use App\Support\CurrentBusiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\CreatesMerchant;
use Tests\TestCase;

class SocialOrderPhaseOneTest extends TestCase
{
    use CreatesMerchant;
    use RefreshDatabase;

    public function test_customers_are_scoped_to_the_authenticated_business(): void
    {
        [$owner, $business] = $this->createMerchant();
        [$otherOwner, $otherBusiness] = $this->createMerchant(['name' => 'Other Boutique']);
        app(CurrentBusiness::class)->set($business);
        $this->actingAs($owner);
        $customer = $this->createCustomer('Local Customer', '03001234567');
        app(CurrentBusiness::class)->set($otherBusiness);
        $foreignCustomer = $this->createCustomer('Private Customer', '03007654321');

        $this->actingAs($owner)->get(route('customers.show', $foreignCustomer))->assertNotFound();

        app(CurrentBusiness::class)->set($business);
        $response = $this->actingAs($owner)->get(route('customers.show', $customer));
        $response->assertOk()->assertSee('Local Customer');
        $this->assertNotSame($owner->id, $otherOwner->id);
    }

    public function test_order_totals_are_calculated_and_stock_changes_only_on_confirmation(): void
    {
        $this->actAsMerchant();
        $customer = $this->createCustomer('Ali Ahmed', '03001234567');
        $variant = $this->createProductVariant('Black Suit', 'SUIT-BLK-M', '1000.00', 5);

        $order = app(OrderService::class)->create([
            'customer_id' => $customer->id,
            'order_source' => 'whatsapp',
            'order_date' => '2026-12-26',
            'discount' => '100.00',
            'delivery_charges' => '200.00',
            'payment_method' => 'cod',
            'delivery_address' => $customer->address,
            'total' => '0.01',
            'items' => [['variant_id' => $variant->id, 'quantity' => 2]],
        ], auth()->user());

        $this->assertSame('2100.00', (string) $order->total);
        $this->assertSame(5, $variant->fresh()->stock_quantity);
        $this->assertSame('unpaid', $order->payment_status->value);

        $order = app(OrderService::class)->transition($order, OrderStatus::Confirmed, auth()->user());

        $this->assertSame(3, $variant->fresh()->stock_quantity);
        $this->assertNotNull($order->stock_deducted_at);
        $this->assertDatabaseHas('order_status_histories', [
            'order_id' => $order->id,
            'previous_status' => 'pending',
            'new_status' => 'confirmed',
        ]);

        try {
            app(OrderService::class)->transition($order, OrderStatus::Confirmed, auth()->user());
            $this->fail('Repeating the same status must be rejected.');
        } catch (DomainException $exception) {
            $this->assertSame('The order is already in that status.', $exception->getMessage());
        }

        $this->assertSame(3, $variant->fresh()->stock_quantity);
    }

    public function test_cancelling_a_confirmed_order_restores_stock_once(): void
    {
        $this->actAsMerchant();
        $customer = $this->createCustomer('Ali Ahmed', '03001234567');
        $variant = $this->createProductVariant('Black Suit', 'SUIT-BLK-M', '1000.00', 4);
        $order = $this->createOrder($customer, $variant, 2);
        $service = app(OrderService::class);
        $service->transition($order, OrderStatus::Confirmed, auth()->user());
        $cancelled = $service->transition($order->fresh(), OrderStatus::Cancelled, auth()->user());

        $this->assertSame(4, $variant->fresh()->stock_quantity);
        $this->assertNull($cancelled->stock_deducted_at);
        $this->assertSame(3, $cancelled->statusHistories()->count());
    }

    public function test_partial_payments_update_balance_without_treating_cod_as_collected(): void
    {
        $this->actAsMerchant();
        $customer = $this->createCustomer('Ali Ahmed', '03001234567');
        $variant = $this->createProductVariant('Black Suit', 'SUIT-BLK-M', '1000.00', 4);
        $order = $this->createOrder($customer, $variant, 2);
        $payment = app(PaymentService::class)->record($order, [
            'amount' => '500.00',
            'payment_method' => 'easypaisa',
            'payment_date' => '2026-12-26',
            'status' => 'successful',
        ]);

        $order->refresh();
        $this->assertSame('500.00', (string) $order->amount_paid);
        $this->assertSame('1500.00', $order->outstanding());
        $this->assertSame('partially_paid', $order->payment_status->value);
        $this->assertSame('successful', $payment->status);
    }

    public function test_payment_cannot_exceed_outstanding_balance(): void
    {
        $this->actAsMerchant();
        $customer = $this->createCustomer('Ali Ahmed', '03001234567');
        $variant = $this->createProductVariant('Black Suit', 'SUIT-BLK-M', '1000.00', 4);
        $order = $this->createOrder($customer, $variant, 1);

        try {
            app(PaymentService::class)->record($order, [
                'amount' => '1000.01',
                'payment_method' => 'cash',
                'payment_date' => '2026-12-26',
            ]);
            $this->fail('An overpayment should be rejected.');
        } catch (DomainException $exception) {
            $this->assertSame('Payment cannot exceed the outstanding balance of 1000.00.', $exception->getMessage());
        }

        $this->assertDatabaseCount('payments', 0);
        $this->assertSame('0.00', (string) $order->fresh()->amount_paid);
    }

    public function test_dashboard_excludes_refunded_payments_from_collected_amount(): void
    {
        $this->actAsMerchant();
        $customer = $this->createCustomer('Ali Ahmed', '03001234567');
        $variant = $this->createProductVariant('Black Suit', 'SUIT-BLK-M', '1000.00', 4);
        $order = $this->createOrder($customer, $variant, 1);
        $orders = app(OrderService::class);
        $order = $orders->transition($order, OrderStatus::Confirmed, auth()->user());
        $payments = app(PaymentService::class);
        $payments->record($order, [
            'amount' => '1000.00',
            'payment_method' => 'cash',
            'payment_date' => '2026-12-26',
        ]);
        $payments->record($order->fresh(), [
            'amount' => '1000.00',
            'payment_method' => 'cash',
            'payment_date' => '2026-12-26',
            'status' => 'refunded',
        ]);

        $metrics = app(DashboardService::class)->metrics('2026-12-26', '2026-12-26');

        $this->assertSame('0.00', $metrics['paid']);
        $this->assertSame('1000.00', $metrics['outstanding']);
        $this->assertSame('1000.00', $metrics['sales']);
    }

    public function test_pasted_message_extracts_details_into_a_reviewable_draft(): void
    {
        $draft = app(WhatsAppOrderExtractor::class)->extract('Assalam o Alaikum, mujhe 2 black suits chahiye size medium aur 1 white suit size large. Name: Ali Ahmed. Mobile: 03001234567. Address: House 25, Model Town, Lahore.');

        $this->assertSame('Ali Ahmed', $draft['name']);
        $this->assertSame('03001234567', $draft['phone']);
        $this->assertSame('Lahore', $draft['city']);
        $this->assertCount(2, $draft['items']);
        $this->assertSame(2, $draft['items'][0]['quantity']);
        $this->assertSame('M', $draft['items'][0]['size']);
        $this->assertSame('Black', $draft['items'][0]['color']);
    }

    public function test_message_order_is_not_created_until_the_merchant_reviews_and_saves_it(): void
    {
        $this->actAsMerchant();
        $black = $this->createProductVariant('Black Suit', 'SUIT-BLK-M', '1000.00', 4);
        $white = app(ProductService::class)->save([
            'name' => 'White Suit',
            'sku' => 'SUIT-WHT',
            'base_price' => '1200.00',
            'variants' => [['size' => 'L', 'color' => 'White', 'stock_quantity' => 3]],
        ])->variants()->firstOrFail();

        $component = Livewire::test(OrderFromMessage::class)
            ->set('message', 'Name: Ali Ahmed. Mobile: 03001234567. Address: House 25, Lahore. 2 black suits size medium and 1 white suit size large.')
            ->call('extract')
            ->assertSet('extracted', true);

        $this->assertDatabaseCount('orders', 0);
        $component
            ->set('items.0.variant_id', $black->id)
            ->set('items.1.variant_id', $white->id)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseHas('orders', ['original_customer_message' => 'Name: Ali Ahmed. Mobile: 03001234567. Address: House 25, Lahore. 2 black suits size medium and 1 white suit size large.']);
    }

    public function test_order_csv_export_only_contains_the_current_business_orders(): void
    {
        [$owner, $business] = $this->createMerchant();
        [$otherOwner, $otherBusiness] = $this->createMerchant(['name' => 'Other Boutique']);
        app(CurrentBusiness::class)->set($business);
        $this->actingAs($owner);
        $customer = $this->createCustomer('Local Customer', '03001234567');
        $variant = $this->createProductVariant('Local Suit', 'LOCAL-1', '1000.00', 3);
        $localOrder = $this->createOrder($customer, $variant, 1);
        app(CurrentBusiness::class)->set($otherBusiness);
        $this->actingAs($otherOwner);
        $otherCustomer = $this->createCustomer('Foreign Customer', '03007654321');
        $otherVariant = $this->createProductVariant('Private Suit', 'PRIVATE-1', '1500.00', 3);
        $this->createOrder($otherCustomer, $otherVariant, 1);

        $response = $this->actingAs($owner)->get(route('exports.orders.csv'));

        $response->assertOk();
        $content = $response->streamedContent();
        $this->assertStringContainsString($localOrder->order_number, $content);
        $this->assertStringNotContainsString('Foreign Customer', $content);
        $this->assertNotSame($owner->id, $otherOwner->id);
    }

    public function test_products_and_variants_can_be_managed_by_their_business(): void
    {
        $this->actAsMerchant();
        $product = app(ProductService::class)->save([
            'name' => 'Summer Suit',
            'sku' => 'SUMMER-1',
            'base_price' => '2400.00',
            'variants' => [['size' => 'M', 'color' => 'Blue', 'sku' => 'SUMMER-M-B', 'stock_quantity' => 6]],
        ]);

        $this->assertModelExists($product);
        $this->assertSame(1, $product->variants()->count());
        $this->assertSame(6, $product->variants()->first()->stock_quantity);
    }

    public function test_api_returns_not_found_for_another_business_customer(): void
    {
        [$owner, $business] = $this->createMerchant();
        [, $otherBusiness] = $this->createMerchant(['name' => 'Other Boutique']);
        app(CurrentBusiness::class)->set($otherBusiness);
        $foreignCustomer = $this->createCustomer('Private Customer', '03007654321');
        app(CurrentBusiness::class)->set($business);
        Sanctum::actingAs($owner);

        $this->getJson('/api/v1/customers/'.$foreignCustomer->id)->assertNotFound();
    }

    public function test_order_pdf_export_uses_a_pdf_response(): void
    {
        $this->actAsMerchant();
        $customer = $this->createCustomer('Ali Ahmed', '03001234567');
        $variant = $this->createProductVariant('Black Suit', 'SUIT-BLK-M', '1000.00', 4);
        $this->createOrder($customer, $variant, 1);

        $response = $this->get(route('exports.orders.pdf'));

        $response->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $response->headers->get('content-type'));
    }

    public function test_sales_csv_and_pdf_exports_accept_a_valid_date_range(): void
    {
        $this->actAsMerchant();
        $customer = $this->createCustomer('Ali Ahmed', '03001234567');
        $variant = $this->createProductVariant('Black Suit', 'SUIT-BLK-M', '1000.00', 4);
        $order = $this->createOrder($customer, $variant, 1);
        app(OrderService::class)->transition($order, OrderStatus::Confirmed, auth()->user());

        $csv = $this->get(route('exports.sales.csv', ['from' => '2026-12-26', 'to' => '2026-12-26']));
        $csv->assertOk();
        $this->assertStringContainsString('1000.00', $csv->streamedContent());

        $pdf = $this->get(route('exports.sales.pdf', ['from' => '2026-12-26', 'to' => '2026-12-26']));
        $pdf->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdf->headers->get('content-type'));
    }

    public function test_manual_order_form_creates_a_server_priced_order(): void
    {
        $this->actAsMerchant();
        $customer = $this->createCustomer('Ali Ahmed', '03001234567');
        $variant = $this->createProductVariant('Black Suit', 'SUIT-BLK-M', '1000.00', 4);

        Livewire::test(OrderForm::class)
            ->set('customer_id', (string) $customer->id)
            ->set('delivery_address', $customer->address)
            ->set('items.0.variant_id', (string) $variant->id)
            ->set('items.0.quantity', 2)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('orders', [
            'customer_id' => $customer->id,
            'subtotal' => '2000.00',
            'total' => '2000.00',
            'order_status' => 'pending',
        ]);
        $this->assertSame(4, $variant->fresh()->stock_quantity);
    }

    public function test_api_order_confirmation_deducts_stock(): void
    {
        $this->actAsMerchant();
        $customer = $this->createCustomer('Ali Ahmed', '03001234567');
        $variant = $this->createProductVariant('Black Suit', 'SUIT-BLK-M', '1000.00', 4);
        $order = $this->createOrder($customer, $variant, 2);
        Sanctum::actingAs(auth()->user());

        $response = $this->postJson('/api/v1/orders/'.$order->id.'/status', ['status' => 'confirmed']);

        $response->assertOk()->assertJsonPath('data.order_status', 'confirmed');
        $this->assertSame(2, $variant->fresh()->stock_quantity);
    }

    public function test_api_registration_creates_a_business_and_returns_a_bearer_token(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Api Merchant',
            'business_name' => 'Api Boutique',
            'email' => 'api-merchant@example.test',
            'password' => 'strong-password',
            'password_confirmation' => 'strong-password',
        ]);

        $response->assertCreated()->assertJsonPath('data.user.name', 'Api Merchant');
        $this->assertNotEmpty($response->json('data.token'));
        $this->assertDatabaseHas('businesses', ['name' => 'Api Boutique']);
    }

    public function test_api_catalog_requires_authentication(): void
    {
        $this->getJson('/api/v1/customers')->assertUnauthorized();
    }

    public function test_duplicate_customer_number_is_rejected_with_existing_record(): void
    {
        $this->actAsMerchant();
        $customer = $this->createCustomer('Existing Customer', '03001234567');

        try {
            $this->createCustomer('Duplicate Customer', '+923001234567');
            $this->fail('A normalized duplicate phone should be rejected.');
        } catch (DuplicateCustomerException $exception) {
            $this->assertSame($customer->id, $exception->customer->id);
        }

        $this->assertDatabaseCount('customers', 1);
    }

    public function test_tenant_models_return_no_records_without_business_context(): void
    {
        [, $business] = $this->createMerchant();
        app(CurrentBusiness::class)->set($business);
        $this->createCustomer('Private Customer', '03001234567');
        app(CurrentBusiness::class)->set(null);

        $this->assertSame(0, Customer::query()->count());
    }

    public function test_livewire_customer_create_persists_normalized_phone(): void
    {
        $this->actAsMerchant();

        Livewire::test(CustomerForm::class)
            ->set('name', 'Ayesha Khan')
            ->set('phone', '+923001234567')
            ->set('city', 'Lahore')
            ->set('address', 'House 12, Lahore')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('customers.show', Customer::query()->where('name', 'Ayesha Khan')->first()));

        $this->assertDatabaseHas('customers', ['name' => 'Ayesha Khan', 'normalized_phone' => '923001234567']);
    }

    public function test_livewire_customer_edit_updates_the_existing_record(): void
    {
        $this->actAsMerchant();
        $customer = $this->createCustomer('Ayesha Khan', '03001234567');

        Livewire::test(CustomerForm::class, ['customer' => $customer])
            ->set('name', 'Ayesha Ahmed')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('customers.show', $customer));

        $this->assertDatabaseHas('customers', ['id' => $customer->id, 'name' => 'Ayesha Ahmed']);
    }

    public function test_livewire_product_edit_updates_a_product_with_optional_fields_empty(): void
    {
        $this->actAsMerchant();
        $product = app(ProductService::class)->save([
            'name' => 'Summer Suit',
            'sku' => 'SUMMER-1',
            'base_price' => '2400.00',
            'variants' => [['size' => 'M', 'color' => 'Blue', 'stock_quantity' => 6]],
        ]);

        Livewire::test(ProductForm::class, ['product' => $product])
            ->set('name', 'Summer Suit Updated')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('products.index'));

        $this->assertDatabaseHas('products', ['id' => $product->id, 'name' => 'Summer Suit Updated']);
    }

    public function test_phase_one_business_pages_render_for_an_authenticated_merchant(): void
    {
        $this->actAsMerchant();

        foreach (['dashboard', 'customers.index', 'customers.create', 'products.index', 'products.create', 'orders.index', 'orders.create', 'orders.from-message', 'reports.index', 'settings.edit'] as $route) {
            $this->get(route($route))->assertOk();
        }
    }

    public function test_customer_product_and_order_detail_pages_render(): void
    {
        $this->actAsMerchant();
        $customer = $this->createCustomer('Ali Ahmed', '03001234567');
        $variant = $this->createProductVariant('Black Suit', 'SUIT-BLK-M', '1000.00', 4);
        $order = $this->createOrder($customer, $variant, 1);

        $this->get(route('customers.show', $customer))->assertOk()->assertSee('Ali Ahmed');
        $this->get(route('products.edit', $variant->product))->assertOk()->assertSee('Black Suit');
        $this->get(route('orders.show', $order))->assertOk()->assertSee($order->order_number);
    }

    private function createCustomer(string $name, string $phone): Customer
    {
        return app(CustomerService::class)->save([
            'name' => $name,
            'phone' => $phone,
            'city' => 'Lahore',
            'address' => 'House 25, Lahore',
        ]);
    }

    private function createProductVariant(string $name, string $sku, string $price, int $stock): ProductVariant
    {
        $product = app(ProductService::class)->save([
            'name' => $name,
            'sku' => $sku,
            'base_price' => $price,
            'variants' => [['size' => 'M', 'color' => 'Black', 'stock_quantity' => $stock]],
        ]);

        return $product->variants()->firstOrFail();
    }

    private function createOrder(Customer $customer, ProductVariant $variant, int $quantity): Order
    {
        return app(OrderService::class)->create([
            'customer_id' => $customer->id,
            'order_source' => 'whatsapp',
            'order_date' => '2026-12-26',
            'discount' => '0.00',
            'delivery_charges' => '0.00',
            'payment_method' => 'cod',
            'delivery_address' => $customer->address,
            'items' => [['variant_id' => $variant->id, 'quantity' => $quantity]],
        ], auth()->user());
    }
}
