<?php

use App\Http\Controllers\Api\LogisticsController;
use App\Http\Controllers\Api\Vendor\VendorAuthController;
use App\Http\Controllers\Api\Vendor\VendorDashboardController;
use App\Http\Controllers\Api\Vendor\VendorLogisticsController;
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
        Route::post('/{order}/dispatch-peearns', [VendorLogisticsController::class, 'dispatchOrder'])->name('dispatch-peearns');
    });

    // Vendor Peearns Logistics
    Route::prefix('logistics')->name('logistics.')->group(function (): void {
        Route::get('/locations', [LogisticsController::class, 'locations'])->name('locations');
        Route::post('/quote', [LogisticsController::class, 'quote'])->name('quote');
        Route::get('/errands', [VendorLogisticsController::class, 'index'])->name('errands.index');
        Route::post('/errands', [VendorLogisticsController::class, 'store'])->name('errands.store');
        Route::post('/errands/verify-payment', [LogisticsController::class, 'verifyPayment'])->name('errands.verify-payment');
        Route::get('/errands/{logisticsErrand}', [LogisticsController::class, 'show'])->name('errands.show');
        Route::put('/errands/{logisticsErrand}/status', [LogisticsController::class, 'updateStatus'])->name('errands.status');
        Route::put('/errands/{logisticsErrand}/runner', [LogisticsController::class, 'updateRunner'])->name('errands.runner');
        Route::post('/errands/{logisticsErrand}/topup', [LogisticsController::class, 'topup'])->name('errands.topup');

        Route::get('/errands/{logisticsErrand}/chat/{runnerId}', [LogisticsController::class, 'loadConversations'])->name('errands.chat.index');
        Route::post('/errands/{logisticsErrand}/chat/{runnerId}', [LogisticsController::class, 'sendChat'])->name('errands.chat.send');
        Route::delete('/errands/{logisticsErrand}/chat/{runnerId}', [LogisticsController::class, 'deleteChat'])->name('errands.chat.delete');
        Route::get('/errands/{logisticsErrand}/chat/attachments/{messageId}/image', [LogisticsController::class, 'imageAttachment'])->name('errands.chat.image');
        Route::get('/errands/{logisticsErrand}/chat/attachments/{messageId}/download', [LogisticsController::class, 'downloadAttachment'])->name('errands.chat.download');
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
