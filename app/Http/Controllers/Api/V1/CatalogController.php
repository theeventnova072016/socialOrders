<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Queries\OrderFilter;
use App\Services\CustomerService;
use App\Services\DashboardService;
use App\Services\OrderService;
use App\Services\PaymentService;
use App\Services\ProductService;
use App\Services\RegistrationService;
use App\Support\BusinessPermissions;
use App\Support\CurrentBusiness;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class CatalogController extends Controller
{
    public function register(Request $request, RegistrationService $registration): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'business_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'confirmed', 'min:8'],
        ]);
        $user = $registration->register($data['name'], $data['email'], $data['password'], $data['business_name']);
        event(new Registered($user));
        $token = $user->createToken('socialorder-api')->plainTextToken;

        return response()->json(['data' => ['user' => $user, 'token' => $token]], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt($data)) {
            return response()->json(['message' => 'The provided credentials are invalid.'], 401);
        }

        /** @var User $user */
        $user = $request->user();
        $token = $user->createToken('socialorder-api')->plainTextToken;

        return response()->json(['data' => ['user' => $user, 'token' => $token]]);
    }

    public function user(Request $request): JsonResponse
    {
        return response()->json(['data' => $request->user()->load('businesses')]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Logged out.']);
    }

    public function customers(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Customer::class);
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
        ]);
        $customers = Customer::query()
            ->withCount('orders')
            ->when($data['search'] ?? null, fn ($query, $search) => $query->where(fn ($inner) => $inner->where('name', 'like', '%'.$search.'%')->orWhere('phone', 'like', '%'.$search.'%')))
            ->when($data['city'] ?? null, fn ($query, $city) => $query->where('city', $city))
            ->orderBy('name')
            ->paginate(20);

        return response()->json(['data' => $customers->items(), 'meta' => ['current_page' => $customers->currentPage(), 'last_page' => $customers->lastPage(), 'total' => $customers->total()]]);
    }

    public function storeCustomer(Request $request, CustomerService $customers): JsonResponse
    {
        Gate::authorize('create', Customer::class);
        $data = $this->customerData($request);

        try {
            $customer = $customers->save($data);
        } catch (DomainException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json(['data' => $customer], 201);
    }

    public function showCustomer(Customer $customer): JsonResponse
    {
        Gate::authorize('view', $customer);

        return response()->json(['data' => $customer->loadCount('orders')->load('orders.items')]);
    }

    public function updateCustomer(Request $request, Customer $customer, CustomerService $customers): JsonResponse
    {
        Gate::authorize('update', $customer);
        $data = $this->customerData($request);

        try {
            $customer = $customers->save($data, $customer);
        } catch (DomainException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json(['data' => $customer]);
    }

    public function destroyCustomer(Customer $customer, CustomerService $customers): JsonResponse
    {
        Gate::authorize('delete', $customer);

        try {
            $customers->delete($customer);
        } catch (DomainException $exception) {
            return response()->json(['message' => $exception->getMessage()], 409);
        }

        return response()->json(status: 204);
    }

    public function products(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Product::class);
        $data = $request->validate(['search' => ['nullable', 'string', 'max:255']]);
        $products = Product::query()->with('variants')
            ->when($data['search'] ?? null, fn ($query, $search) => $query->where(fn ($inner) => $inner->where('name', 'like', '%'.$search.'%')->orWhere('sku', 'like', '%'.$search.'%')))
            ->orderBy('name')->paginate(20);

        return response()->json(['data' => $products->items(), 'meta' => ['current_page' => $products->currentPage(), 'last_page' => $products->lastPage(), 'total' => $products->total()]]);
    }

    public function storeProduct(Request $request, ProductService $products): JsonResponse
    {
        Gate::authorize('create', Product::class);
        $data = $this->productData($request);

        try {
            $product = $products->save($data);
        } catch (DomainException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json(['data' => $product], 201);
    }

    public function updateProduct(Request $request, Product $product, ProductService $products): JsonResponse
    {
        Gate::authorize('update', $product);
        $data = $this->productData($request, $product);

        try {
            $product = $products->save($data, $product);
        } catch (DomainException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json(['data' => $product]);
    }

    public function variants(Product $product): JsonResponse
    {
        Gate::authorize('view', $product);

        return response()->json(['data' => $product->variants()->orderBy('size')->orderBy('color')->get()]);
    }

    public function orders(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Order::class);
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'order_status' => ['nullable', 'string', 'in:pending,confirmed,processing,ready_to_ship,dispatched,delivered,cancelled,returned'],
            'payment_status' => ['nullable', 'string', 'in:unpaid,partially_paid,paid,refunded'],
            'source' => ['nullable', 'string', 'in:whatsapp,instagram,facebook,phone,other'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $filter = new OrderFilter($data['search'] ?? null, $data['order_status'] ?? null, $data['payment_status'] ?? null, $data['source'] ?? null, $data['from'] ?? null, $data['to'] ?? null);
        $orders = $filter->apply(Order::query()->with(['customer', 'items']))->paginate(20);
        if (! app(BusinessPermissions::class)->allows($request->user(), 'payments.view')) {
            foreach ($orders->getCollection() as $order) {
                $this->hideFinancialFields($order);
            }
        }

        return response()->json(['data' => $orders->items(), 'meta' => ['current_page' => $orders->currentPage(), 'last_page' => $orders->lastPage(), 'total' => $orders->total()]]);
    }

    public function storeOrder(Request $request, OrderService $orders): JsonResponse
    {
        Gate::authorize('create', Order::class);
        $businessId = app(CurrentBusiness::class)->require()->id;
        $data = $request->validate([
            'customer_id' => ['nullable', 'integer'],
            'customer_name' => ['required_without:customer_id', 'nullable', 'string', 'max:255'],
            'customer_phone' => ['required_without:customer_id', 'nullable', 'string', 'max:30'],
            'customer_city' => ['required_without:customer_id', 'nullable', 'string', 'max:100'],
            'customer_address' => ['required_without:customer_id', 'nullable', 'string', 'max:2000'],
            'order_source' => ['required', Rule::enum(OrderSource::class)],
            'order_date' => ['required', 'date'],
            'discount' => ['nullable', 'decimal:0,2', 'min:0'],
            'delivery_charges' => ['nullable', 'decimal:0,2', 'min:0'],
            'payment_method' => ['required', Rule::enum(PaymentMethod::class)],
            'fulfillment_warehouse_id' => ['nullable', 'integer', Rule::exists('warehouses', 'id')->where('business_id', $businessId)->where('is_active', true)],
            'delivery_address' => ['required', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'original_customer_message' => ['nullable', 'string', 'max:10000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.variant_id' => ['required', 'integer', Rule::exists('product_variants', 'id')->where('business_id', $businessId)],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_price' => ['nullable', 'decimal:0,2', 'min:0'],
        ]);

        try {
            $order = $orders->create($data, $request->user());
        } catch (DomainException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json(['data' => $order], 201);
    }

    public function showOrder(Order $order): JsonResponse
    {
        Gate::authorize('view', $order);

        $order->load(['customer', 'items', 'statusHistories.actor']);
        if (app(BusinessPermissions::class)->allows(auth()->user(), 'payments.view')) {
            $order->load('payments');
        } else {
            $this->hideFinancialFields($order);
        }

        return response()->json(['data' => $order]);
    }

    public function transitionOrder(Request $request, Order $order, OrderService $orders): JsonResponse
    {
        Gate::authorize('update', $order);
        $data = $request->validate([
            'status' => ['required', Rule::enum(OrderStatus::class)],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $order = $orders->transition($order, OrderStatus::from($data['status']), $request->user(), $data['notes'] ?? null);
        } catch (DomainException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json(['data' => $order]);
    }

    public function storePayment(Request $request, Order $order, PaymentService $payments): JsonResponse
    {
        Gate::authorize('update', $order);
        abort_unless(app(BusinessPermissions::class)->allows($request->user(), 'payments.record'), 403);
        $data = $request->validate([
            'amount' => ['required', 'decimal:0,2', 'gt:0'],
            'payment_method' => ['required', Rule::enum(PaymentMethod::class)],
            'payment_reference' => ['nullable', 'string', 'max:255'],
            'payment_date' => ['required', 'date'],
            'status' => ['nullable', 'in:successful,refunded'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $payment = $payments->record($order, $data);
        } catch (DomainException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json(['data' => $payment], 201);
    }

    public function dashboard(Request $request, DashboardService $dashboard): JsonResponse
    {
        abort_unless(app(BusinessPermissions::class)->allows($request->user(), 'reports.view'), 403);
        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        return response()->json(['data' => $dashboard->metrics($data['from'] ?? null, $data['to'] ?? null)]);
    }

    public function integrations(): JsonResponse
    {
        $businessId = app(CurrentBusiness::class)->require()->id;
        $savedStatuses = DB::table('integration_connections')
            ->where('business_id', $businessId)
            ->get(['provider', 'category', 'status', 'verified_at'])
            ->keyBy(fn (object $connection): string => $connection->category.':'.$connection->provider);

        $integrations = [
            ['provider' => 'whatsapp_cloud_api', 'category' => 'messaging', 'name' => 'WhatsApp Cloud API', 'requires' => 'Meta app, eligible WhatsApp Business account, permissions, token, and a public HTTPS webhook.'],
            ['provider' => 'instagram_messaging', 'category' => 'messaging', 'name' => 'Instagram Messaging', 'requires' => 'Eligible professional account, Meta app permissions, token, and webhook setup.'],
            ['provider' => 'facebook_messenger', 'category' => 'messaging', 'name' => 'Facebook Messenger', 'requires' => 'Eligible Facebook Page, Meta app permissions, Page token, and webhook setup.'],
            ['provider' => 'courier', 'category' => 'courier', 'name' => 'Courier booking and tracking', 'requires' => 'A selected courier, merchant account, official API documentation, and sandbox credentials.'],
            ['provider' => 'ai_extraction', 'category' => 'ai', 'name' => 'AI message extraction', 'requires' => 'A selected AI provider, server-side key, and an approved data-retention choice.'],
            ['provider' => 'subscription_billing', 'category' => 'billing', 'name' => 'SocialOrder subscription billing', 'requires' => 'An eligible payment provider and approved merchant account with verified server-side callbacks.'],
        ];

        foreach ($integrations as &$integration) {
            $key = $integration['category'].':'.$integration['provider'];
            $connection = $savedStatuses->get($key);
            $integration['status'] = $connection?->status ?? 'not_configured';
            $integration['verified_at'] = $connection?->verified_at;
            $integration['platform_available'] = (bool) DB::table('platform_integrations')->where('provider', $integration['provider'])->value('is_available');
            $integration['live_actions_enabled'] = false;
        }
        unset($integration);

        return response()->json(['data' => $integrations]);
    }

    private function hideFinancialFields(Order $order): void
    {
        $order->makeHidden(['subtotal', 'discount', 'delivery_charges', 'total', 'amount_paid', 'payment_method', 'payment_status']);
        $order->items->each(fn ($item) => $item->makeHidden(['unit_price', 'subtotal']));
    }

    private function customerData(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:30'],
            'whatsapp_number' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'city' => ['required', 'string', 'max:100'],
            'address' => ['required', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);
    }

    private function productData(Request $request, ?Product $product = null): array
    {
        $businessId = app(CurrentBusiness::class)->require()->id;

        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'sku' => ['required', 'string', 'max:100', Rule::unique('products', 'sku')->where('business_id', $businessId)->ignore($product?->id)],
            'description' => ['nullable', 'string', 'max:10000'],
            'category' => ['nullable', 'string', 'max:100'],
            'base_price' => ['required', 'decimal:0,2', 'min:0'],
            'cost_price' => ['nullable', 'decimal:0,2', 'min:0'],
            'status' => ['required', 'in:active,inactive'],
            'variants' => ['required', 'array', 'min:1'],
            'variants.*.id' => ['nullable', 'integer'],
            'variants.*.sku' => ['nullable', 'string', 'max:100'],
            'variants.*.size' => ['required', 'string', 'max:50'],
            'variants.*.color' => ['required', 'string', 'max:80'],
            'variants.*.price' => ['nullable', 'decimal:0,2', 'min:0'],
            'variants.*.stock_quantity' => ['required', 'integer', 'min:0'],
            'variants.*.status' => ['required', 'in:active,inactive'],
        ]);
    }
}
