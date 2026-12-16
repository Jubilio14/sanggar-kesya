<?php

use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\CatalogController;
use App\Http\Controllers\WorkspaceController;
use App\Http\Controllers\Pos\PosCustomerController;
use App\Http\Controllers\Pos\RentalController;
use Illuminate\Support\Facades\Route;

Route::get('/', [WorkspaceController::class, 'entry'])->name('home');

Route::middleware('auth')->group(function () {
    // Compatibility entry point for existing starter-kit links and redirects.
    Route::get('dashboard', [WorkspaceController::class, 'entry'])->name('dashboard');

    Route::prefix('admin')->name('admin.')->middleware('superadmin')->group(function () {
        Route::get('/', [WorkspaceController::class, 'admin'])->name('dashboard');
        Route::get('catalog', [CatalogController::class, 'index'])->name('catalog.index');
        Route::post('products', [CatalogController::class, 'storeProduct'])->name('products.store');
        Route::patch('products/{product}', [CatalogController::class, 'updateProduct'])->name('products.update');
        Route::post('products/{product}/stock', [CatalogController::class, 'stock'])->name('products.stock');
        Route::get('products/{product}/history', [CatalogController::class, 'productHistory'])->name('products.history');
        Route::get('customers', [CustomerController::class, 'index'])->name('customers.index');
        Route::post('customers', [CustomerController::class, 'store'])->name('customers.store');
        Route::get('customers/{customer}', [CustomerController::class, 'show'])->name('customers.show');
        Route::patch('customers/{customer}', [CustomerController::class, 'update'])->name('customers.update');
        Route::patch('customers/{customer}/status', [CustomerController::class, 'status'])->name('customers.status');
        Route::get('users', [UserController::class, 'index'])->name('users.index');
        Route::post('users', [UserController::class, 'store'])->name('users.store');
        Route::get('users/{user}', [UserController::class, 'show'])->name('users.show');
        Route::patch('users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::patch('users/{user}/access', [UserController::class, 'updateAccess'])->middleware('throttle:10,1')->name('users.access');
        Route::put('users/{user}/password', [UserController::class, 'resetPassword'])->middleware('throttle:10,1')->name('users.password');
    });

    Route::prefix('pos')->name('pos.')->group(function () {
        Route::get('/', [WorkspaceController::class, 'pos'])->name('dashboard');
        Route::get('customers', [PosCustomerController::class, 'index'])->name('customers.index');
        Route::post('customers', [PosCustomerController::class, 'store'])->middleware('throttle:30,1')->name('customers.store');
        Route::get('products', [RentalController::class, 'products'])->name('products.index');
        Route::get('payment-methods', [RentalController::class, 'paymentMethods'])->name('payment-methods.index');
        Route::post('rentals', [RentalController::class, 'store'])->middleware('throttle:30,1')->name('rentals.store');
    });
});

require __DIR__.'/settings.php';
