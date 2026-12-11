<?php

use App\Http\Controllers\Api\Customer\CustomerOrderController;
use App\Http\Controllers\Api\Customer\CustomerProfileController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Authenticated Customer Routes (/api/customer/*)
|--------------------------------------------------------------------------
*/
Route::middleware('auth:sanctum')->group(function (): void {
    // Customer Orders
    Route::prefix('orders')->name('orders.')->group(function (): void {
        Route::get('/', [CustomerOrderController::class, 'index'])->name('index');
        Route::get('/{order}', [CustomerOrderController::class, 'show'])->name('show');
        Route::post('/{order}/pay', [CustomerOrderController::class, 'pay'])->name('pay');
        Route::post('/{order}/cancel', [CustomerOrderController::class, 'cancel'])->name('cancel');
    });

    // Customer Profile
    Route::prefix('profile')->name('profile.')->group(function (): void {
        Route::get('/', [CustomerProfileController::class, 'show'])->name('show');
        Route::match(['put', 'patch'], '/', [CustomerProfileController::class, 'update'])->name('update');
        Route::post('/change-password', [CustomerProfileController::class, 'changePassword'])->name('change-password');
    });
});
