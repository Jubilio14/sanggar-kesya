<?php

use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\InstitutionController;
use App\Http\Controllers\Admin\PaymentMethodController;
use App\Http\Controllers\Admin\RevenueReportController;
use App\Http\Controllers\Admin\ReceiptTemplateController;
use App\Http\Controllers\Pos\RentalReceiptController;
use App\Http\Controllers\Pos\PrinterController;
use App\Http\Controllers\Admin\RentalSettingController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\CatalogController;
use App\Http\Controllers\WorkspaceController;
use App\Http\Controllers\SessionStatusController;
use App\Http\Controllers\Pos\PosCustomerController;
use App\Http\Controllers\Pos\RentalController;
use App\Http\Controllers\Pos\ProductImageController;
use App\Http\Controllers\Pos\RentalManagementController;
use App\Http\Controllers\Pos\RentalReturnController;
use App\Http\Controllers\Pos\RentalMonitoringController;
use Illuminate\Support\Facades\Route;

Route::get('/', [WorkspaceController::class, 'entry'])->name('home');

Route::middleware('auth')->group(function () {
    Route::get('session/status', SessionStatusController::class)->middleware('throttle:session-check')->name('session.status');

    // Compatibility entry point for existing starter-kit links and redirects.
    Route::get('dashboard', [WorkspaceController::class, 'entry'])->name('dashboard');

    Route::prefix('admin')->name('admin.')->middleware(['superadmin', 'throttle:workspace'])->group(function () {
        Route::get('/', [WorkspaceController::class, 'admin'])->name('dashboard');
        Route::get('catalog', [CatalogController::class, 'index'])->name('catalog.index');
        Route::post('products', [CatalogController::class, 'storeProduct'])->name('products.store');
        Route::patch('products/{product}', [CatalogController::class, 'updateProduct'])->name('products.update');
        Route::get('products/{product}/history', [CatalogController::class, 'productHistory'])->name('products.history');
        Route::get('institutions', [InstitutionController::class, 'index'])->name('institutions.index');
        Route::post('institutions/{institution}', [InstitutionController::class, 'update'])->name('institutions.update');
        Route::post('institutions/{institution}/groups/{group}', [InstitutionController::class, 'updateGroup'])->name('institutions.groups.update');
        Route::get('customers', [CustomerController::class, 'index'])->name('customers.index');
        Route::post('customers', [CustomerController::class, 'store'])->name('customers.store');
        Route::get('customers/{customer}', [CustomerController::class, 'show'])->name('customers.show');
        Route::patch('customers/{customer}', [CustomerController::class, 'update'])->name('customers.update');
        Route::patch('customers/{customer}/status', [CustomerController::class, 'status'])->name('customers.status');
        Route::get('rental-settings', [RentalSettingController::class, 'show'])->name('rental-settings.show');
        Route::patch('rental-settings', [RentalSettingController::class, 'update'])->name('rental-settings.update');
        Route::get('receipt-template', [ReceiptTemplateController::class, 'show'])->name('receipt-template.show');
        Route::patch('receipt-template', [ReceiptTemplateController::class, 'update'])->name('receipt-template.update');
        Route::get('payment-methods', [PaymentMethodController::class, 'index'])->name('payment-methods.index');
        Route::post('payment-methods', [PaymentMethodController::class, 'store'])->name('payment-methods.store');
        Route::get('payment-methods/{paymentMethod}', [PaymentMethodController::class, 'show'])->name('payment-methods.show');
        Route::patch('payment-methods/{paymentMethod}', [PaymentMethodController::class, 'update'])->name('payment-methods.update');
        Route::patch('payment-methods/{paymentMethod}/status', [PaymentMethodController::class, 'status'])->name('payment-methods.status');
        Route::get('revenue-report', [RevenueReportController::class, 'index'])->name('revenue-report.index');
        Route::get('rentals', [RentalManagementController::class, 'adminIndex'])->name('rentals.index');
        Route::get('activity-log', [ActivityLogController::class, 'index'])->name('activity-log.index');
        Route::get('activity-log/export', [ActivityLogController::class, 'export'])->middleware('throttle:report-export')->name('activity-log.export');
        Route::get('revenue-report/export', [RevenueReportController::class, 'export'])->middleware('throttle:report-export')->name('revenue-report.export');
        Route::get('users', [UserController::class, 'index'])->name('users.index');
        Route::post('users', [UserController::class, 'store'])->name('users.store');
        Route::get('users/{user}', [UserController::class, 'show'])->name('users.show');
        Route::patch('users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::patch('users/{user}/access', [UserController::class, 'updateAccess'])->middleware('throttle:account-admin')->name('users.access');
        Route::put('users/{user}/password', [UserController::class, 'resetPassword'])->middleware('throttle:account-admin')->name('users.password');
    });

    Route::prefix('pos')->name('pos.')->middleware('throttle:workspace')->group(function () {
        Route::get('/', [WorkspaceController::class, 'pos'])->name('dashboard');
        Route::get('institutions', [InstitutionController::class, 'options'])->middleware('throttle:pos-search')->name('institutions.index');
        Route::post('institutions', [InstitutionController::class, 'store'])->middleware('throttle:pos-customer-create')->name('institutions.store');
        Route::post('institutions/{institution}/groups', [InstitutionController::class, 'storeGroup'])->middleware('throttle:pos-customer-create')->name('institutions.groups.store');
        Route::get('customers', [PosCustomerController::class, 'index'])->middleware('throttle:pos-search')->name('customers.index');
        Route::post('customers', [PosCustomerController::class, 'store'])->middleware('throttle:pos-customer-create')->name('customers.store');
        Route::get('products', [RentalController::class, 'products'])->middleware('throttle:pos-search')->name('products.index');
        Route::get('products/{product}/image', ProductImageController::class)->name('products.image');
        Route::get('payment-methods', [RentalController::class, 'paymentMethods'])->name('payment-methods.index');
        Route::get('late-fee-policy', [RentalController::class, 'lateFeePolicy'])->name('late-fee-policy.show');
        Route::get('printer', [PrinterController::class, 'show'])->name('printer.show');
        Route::get('monitoring', [RentalMonitoringController::class, 'index'])->name('monitoring.index');
        Route::get('rentals/create', [RentalController::class, 'create'])->name('rentals.create');
        Route::post('rentals', [RentalController::class, 'store'])->middleware('throttle:pos-checkout')->name('rentals.store');
        Route::get('rentals', [RentalManagementController::class, 'index'])->name('rentals.index');
        Route::get('rentals/{rental}/receipt', [RentalReceiptController::class, 'show'])->name('rentals.receipt');
        Route::get('rentals/{rental}', [RentalManagementController::class, 'show'])->name('rentals.show');
        Route::patch('rentals/{rental}', [RentalManagementController::class, 'update'])->middleware(['superadmin', 'throttle:pos-correction'])->name('rentals.update');
        Route::post('rentals/{rental}/settle', [RentalReturnController::class, 'settle'])->middleware('throttle:pos-return')->name('rentals.settle');
        Route::post('rentals/{rental}/return', [RentalReturnController::class, 'store'])->middleware('throttle:pos-return')->name('rentals.return');
        Route::post('rentals/{rental}/cancel', [RentalManagementController::class, 'cancel'])->middleware(['superadmin', 'throttle:pos-correction'])->name('rentals.cancel');
    });
});

require __DIR__.'/settings.php';
