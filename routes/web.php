<?php

use App\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::get('/', [WorkspaceController::class, 'entry'])->name('home');

Route::middleware('auth')->group(function () {
    // Compatibility entry point for existing starter-kit links and redirects.
    Route::get('dashboard', [WorkspaceController::class, 'entry'])->name('dashboard');

    Route::prefix('admin')->name('admin.')->middleware('superadmin')->group(function () {
        Route::get('/', [WorkspaceController::class, 'admin'])->name('dashboard');
    });

    Route::prefix('pos')->name('pos.')->group(function () {
        Route::get('/', [WorkspaceController::class, 'pos'])->name('dashboard');
    });
});

require __DIR__.'/settings.php';
