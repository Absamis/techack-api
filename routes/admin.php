<?php

use App\Http\Controllers\Api\Admin\AdminAuthController;
use App\Http\Controllers\Api\Admin\AdminCustomerController;
use App\Http\Controllers\Api\Admin\AdminDashboardController;
use App\Http\Controllers\Api\Admin\AdminLogisticsController;
use App\Http\Controllers\Api\Admin\AdminOrderController;
use App\Http\Controllers\Api\Admin\AdminProductController;
use App\Http\Controllers\Api\Admin\AdminVendorController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Admin Authentication Routes (/api/admin/auth/*)
|--------------------------------------------------------------------------
*/
Route::prefix('auth')->name('auth.')->group(function (): void {
    Route::post('/login', [AdminAuthController::class, 'login'])
        ->middleware('throttle:admin-auth')
        ->name('login');

    Route::middleware(['auth:sanctum', 'admin'])->group(function (): void {
        Route::get('/me', [AdminAuthController::class, 'me'])->name('me');
        Route::post('/logout', [AdminAuthController::class, 'logout'])->name('logout');
    });
});

/*
|--------------------------------------------------------------------------
| Protected Admin Management Routes (/api/admin/*)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'admin'])->group(function (): void {
    // Platform Dashboard
    Route::get('/dashboard', [AdminDashboardController::class, 'overview'])->name('dashboard');

    // Vendor Management
    Route::prefix('vendors')->name('vendors.')->group(function (): void {
        Route::get('/', [AdminVendorController::class, 'index'])->name('index');
        Route::get('/{vendor}', [AdminVendorController::class, 'show'])->name('show');
        Route::post('/{vendor}/approve', [AdminVendorController::class, 'approve'])->name('approve');
        Route::post('/{vendor}/reject', [AdminVendorController::class, 'reject'])->name('reject');
        Route::post('/{vendor}/suspend', [AdminVendorController::class, 'suspend'])->name('suspend');
        Route::post('/{vendor}/unsuspend', [AdminVendorController::class, 'unsuspend'])->name('unsuspend');
    });

    // Product Management
    Route::prefix('products')->name('products.')->group(function (): void {
        Route::get('/', [AdminProductController::class, 'index'])->name('index');
        Route::get('/{product}', [AdminProductController::class, 'show'])->name('show');
        Route::match(['put', 'patch'], '/{product}', [AdminProductController::class, 'update'])->name('update');
        Route::patch('/{product}/toggle-status', [AdminProductController::class, 'toggleStatus'])->name('toggle-status');
        Route::delete('/{product}', [AdminProductController::class, 'destroy'])->name('destroy');
    });

    // Customer Management
    Route::prefix('customers')->name('customers.')->group(function (): void {
        Route::get('/', [AdminCustomerController::class, 'index'])->name('index');
        Route::get('/{customer}', [AdminCustomerController::class, 'show'])->name('show');
        Route::patch('/{customer}/toggle-status', [AdminCustomerController::class, 'toggleStatus'])->name('toggle-status');
    });

    // Platform Orders Inspection
    Route::prefix('orders')->name('orders.')->group(function (): void {
        Route::get('/', [AdminOrderController::class, 'index'])->name('index');
        Route::get('/{order}', [AdminOrderController::class, 'show'])->name('show');
    });

    // Platform Logistics Inspection
    Route::prefix('logistics')->name('logistics.')->group(function (): void {
        Route::get('/errands', [AdminLogisticsController::class, 'index'])->name('errands.index');
        Route::get('/errands/{logisticsErrand}', [AdminLogisticsController::class, 'show'])->name('errands.show');
    });
});
