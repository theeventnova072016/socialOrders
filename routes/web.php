<?php

use App\Http\Controllers\ExportController;
use App\Livewire\Actions\Logout;
use App\Livewire\Customers\CustomerForm;
use App\Livewire\Customers\CustomerIndex;
use App\Livewire\Customers\CustomerShow;
use App\Livewire\Dashboard;
use App\Livewire\Inbox\InboxIndex;
use App\Livewire\Orders\OrderForm;
use App\Livewire\Orders\OrderFromMessage;
use App\Livewire\Orders\OrderIndex;
use App\Livewire\Orders\OrderShow;
use App\Livewire\Platform\PlansIndex;
use App\Livewire\Platform\PlatformDashboard;
use App\Livewire\Products\ProductForm;
use App\Livewire\Products\ProductIndex;
use App\Livewire\Profile\ProfilePage;
use App\Livewire\Reports\ReportsPage;
use App\Livewire\Settings\BusinessSettings;
use App\Livewire\Settlements\SettlementsIndex;
use App\Livewire\Staff\AcceptInvitation;
use App\Livewire\Staff\StaffIndex;
use App\Livewire\Subscriptions\SubscriptionPage;
use App\Livewire\Warehouses\WarehouseIndex;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
})->name('home');

Route::middleware(['auth', 'verified', 'business:optional'])->group(function () {
    Route::get('dashboard', Dashboard::class)->name('dashboard');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('staff/invitations/{token}', AcceptInvitation::class)->name('staff.invitations.accept');
});

Route::middleware(['auth'])->group(function () {
    Route::get('profile', ProfilePage::class)->name('profile');

    Route::post('logout', function (Logout $logout) {
        $logout();

        return redirect('/');
    })->name('logout');
});

Route::middleware(['auth', 'verified', 'business'])->group(function () {
    Route::get('customers', CustomerIndex::class)->name('customers.index');
    Route::get('customers/create', CustomerForm::class)->name('customers.create');
    Route::get('customers/{customer}', CustomerShow::class)->name('customers.show');
    Route::get('customers/{customer}/edit', CustomerForm::class)->name('customers.edit');

    Route::get('products', ProductIndex::class)->name('products.index');
    Route::get('products/create', ProductForm::class)->name('products.create');
    Route::get('products/{product}/edit', ProductForm::class)->name('products.edit');

    Route::get('orders', OrderIndex::class)->name('orders.index');
    Route::get('orders/create', OrderForm::class)->name('orders.create');
    Route::get('orders/from-message', OrderFromMessage::class)->name('orders.from-message');
    Route::get('orders/{order}', OrderShow::class)->name('orders.show');
    Route::get('orders/{order}/edit', OrderForm::class)->name('orders.edit');

    Route::get('reports', ReportsPage::class)->name('reports.index');
    Route::get('settings', BusinessSettings::class)->name('settings.edit');
    Route::get('staff', StaffIndex::class)->name('staff.index');
    Route::get('settlements', SettlementsIndex::class)->name('settlements.index');
    Route::get('warehouses', WarehouseIndex::class)->name('warehouses.index');
    Route::get('subscription', SubscriptionPage::class)->name('subscription.index');
    Route::get('inbox', InboxIndex::class)->name('inbox.index');

    Route::get('exports/orders.csv', [ExportController::class, 'ordersCsv'])->name('exports.orders.csv');
    Route::get('exports/orders.pdf', [ExportController::class, 'ordersPdf'])->name('exports.orders.pdf');
    Route::get('exports/sales.csv', [ExportController::class, 'salesCsv'])->name('exports.sales.csv');
    Route::get('exports/sales.pdf', [ExportController::class, 'salesPdf'])->name('exports.sales.pdf');
});

Route::middleware(['auth', 'verified', 'platform-admin'])->prefix('platform')->name('platform.')->group(function (): void {
    Route::get('/', PlatformDashboard::class)->name('dashboard');
    Route::get('/plans', PlansIndex::class)->name('plans');
});

require __DIR__.'/auth.php';
