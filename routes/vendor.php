<?php

use App\Http\Controllers\Api\Vendor\VendorAuthController;
use App\Http\Controllers\Api\Vendor\VendorDashboardController;
use App\Http\Controllers\Api\Vendor\VendorOrderController;
use App\Http\Controllers\Api\Vendor\VendorProductController;
use App\Http\Controllers\Api\Vendor\VendorProfileController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Vendor Authentication Routes (/api/vendor/auth/*)
|--------------------------------------------------------------------------
*/
Route::prefix('auth')->name('auth.')->group(function (): void {
    Route::middleware('throttle:vendor-auth')->group(function (): void {
        Route::post('/register', [VendorAuthController::class, 'register'])->name('register');
        Route::post('/login', [VendorAuthController::class, 'login'])->name('login');
        Route::post('/forgot-password', [VendorAuthController::class, 'forgotPassword'])->name('forgot-password');
        Route::post('/reset-password', [VendorAuthController::class, 'resetPassword'])->name('reset-password');
    });

    Route::middleware(['auth:sanctum', 'vendor'])->group(function (): void {
        Route::post('/logout', [VendorAuthController::class, 'logout'])->name('logout');
    });

    Route::middleware(['auth:sanctum', 'vendor:approved'])->group(function (): void {
        Route::get('/me', [VendorAuthController::class, 'me'])->name('me');
        Route::post('/change-password', [VendorAuthController::class, 'changePassword'])->name('change-password');
    });
});

/*
|--------------------------------------------------------------------------
| Approved Vendor Routes (/api/vendor/*)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'vendor:approved'])->group(function (): void {
    // Vendor Dashboard
    Route::get('/dashboard', [VendorDashboardController::class, 'overview'])->name('dashboard');

    // Vendor Products Management
    Route::prefix('products')->name('products.')->group(function (): void {
        Route::get('/', [VendorProductController::class, 'index'])->name('index');
        Route::post('/', [VendorProductController::class, 'store'])->name('store');
        Route::get('/{product}', [VendorProductController::class, 'show'])->name('show');
        Route::match(['put', 'patch'], '/{product}', [VendorProductController::class, 'update'])->name('update');
        Route::patch('/{product}/stock', [VendorProductController::class, 'updateStock'])->name('stock');
        Route::patch('/{product}/toggle-status', [VendorProductController::class, 'toggleStatus'])->name('toggle-status');
        Route::delete('/{product}', [VendorProductController::class, 'destroy'])->name('destroy');
    });

    // Vendor Order Management
    Route::prefix('orders')->name('orders.')->group(function (): void {
        Route::get('/', [VendorOrderController::class, 'index'])->name('index');
        Route::get('/{order}', [VendorOrderController::class, 'show'])->name('show');
        Route::patch('/{order}/status', [VendorOrderController::class, 'updateStatus'])->name('status');
        Route::patch('/{order}/items/{orderItem}/status', [VendorOrderController::class, 'updateItemStatus'])->name('items.status');
    });

    // Vendor Profile Management
    Route::prefix('profile')->name('profile.')->group(function (): void {
        Route::get('/', [VendorProfileController::class, 'show'])->name('show');
        Route::match(['put', 'patch'], '/', [VendorProfileController::class, 'update'])->name('update');
        Route::post('/media', [VendorProfileController::class, 'updateMedia'])->name('media');
        Route::get('/payout', [VendorProfileController::class, 'showPayout'])->name('payout.show');
        Route::match(['put', 'patch'], '/payout', [VendorProfileController::class, 'updatePayout'])->name('payout.update');
    });
});
