<?php

use App\Http\Controllers\Api\V1\CatalogController;
use App\Http\Controllers\Webhooks\MetaWebhookController;
use Illuminate\Support\Facades\Route;

Route::match(['get', 'post'], 'webhooks/meta', MetaWebhookController::class)->middleware('throttle:120,1');

Route::prefix('v1')->group(function () {
    Route::post('auth/register', [CatalogController::class, 'register'])->middleware('throttle:6,1');
    Route::post('auth/login', [CatalogController::class, 'login'])->middleware('throttle:6,1');

    Route::middleware(['auth:sanctum', 'verified', 'business'])->group(function () {
        Route::get('auth/user', [CatalogController::class, 'user']);
        Route::post('auth/logout', [CatalogController::class, 'logout']);

        Route::get('customers', [CatalogController::class, 'customers']);
        Route::post('customers', [CatalogController::class, 'storeCustomer']);
        Route::get('customers/{customer}', [CatalogController::class, 'showCustomer']);
        Route::put('customers/{customer}', [CatalogController::class, 'updateCustomer']);
        Route::delete('customers/{customer}', [CatalogController::class, 'destroyCustomer']);

        Route::get('products', [CatalogController::class, 'products']);
        Route::post('products', [CatalogController::class, 'storeProduct']);
        Route::put('products/{product}', [CatalogController::class, 'updateProduct']);
        Route::get('products/{product}/variants', [CatalogController::class, 'variants']);

        Route::get('orders', [CatalogController::class, 'orders']);
        Route::post('orders', [CatalogController::class, 'storeOrder']);
        Route::get('orders/{order}', [CatalogController::class, 'showOrder']);
        Route::post('orders/{order}/status', [CatalogController::class, 'transitionOrder']);
        Route::post('orders/{order}/payments', [CatalogController::class, 'storePayment']);

        Route::get('dashboard', [CatalogController::class, 'dashboard']);
        Route::get('integrations', [CatalogController::class, 'integrations']);
    });
});
