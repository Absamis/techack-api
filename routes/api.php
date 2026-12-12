<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CartController;
use App\Http\Controllers\Api\CheckoutController;
use App\Http\Controllers\Api\LogisticsController;
use App\Http\Controllers\Api\PeearnsWebhookController;
use App\Http\Controllers\Api\ProductController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public Routes
|--------------------------------------------------------------------------
*/

// Authentication
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

// Public Products API (Fetch products)
Route::get('/products', [ProductController::class, 'index']);
Route::get('/products/{product}', [ProductController::class, 'show']);

// Public prefix alias (optional convenience)
Route::prefix('public')->group(function (): void {
    Route::get('/products', [ProductController::class, 'index']);
    Route::get('/products/{product}', [ProductController::class, 'show']);
});

// Shopping Cart (supports both guest X-Cart-Token and authenticated Sanctum customers)
Route::prefix('cart')->name('cart.')->group(function (): void {
    Route::get('/', [CartController::class, 'show'])->name('show');
    Route::post('/items', [CartController::class, 'addItem'])->name('items.add');
    Route::patch('/items/{cartItem}', [CartController::class, 'updateItem'])->name('items.update');
    Route::delete('/items/{cartItem}', [CartController::class, 'removeItem'])->name('items.remove');
    Route::delete('/', [CartController::class, 'clear'])->name('clear');
    Route::post('/merge', [CartController::class, 'merge'])
        ->middleware('auth:sanctum')
        ->name('merge');
});

// Checkout (Guest with inline password OR authenticated customer)
Route::post('/checkout', [CheckoutController::class, 'store'])->name('checkout');

// Peearns Webhooks
Route::post('/webhooks/peearns', PeearnsWebhookController::class)->name('webhooks.peearns');

// Logistics (Peearns Locations, Quotes & Direct User Deliveries)
Route::prefix('logistics')->name('logistics.')->group(function (): void {
    Route::get('/locations', [LogisticsController::class, 'locations'])->name('locations');
    Route::post('/quote', [LogisticsController::class, 'quote'])->name('quote');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('/errands', [LogisticsController::class, 'index'])->name('errands.index');
        Route::post('/errands', [LogisticsController::class, 'store'])->name('errands.store');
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
});

/*
|--------------------------------------------------------------------------
| Protected Routes (Requires Laravel Sanctum Token)
|--------------------------------------------------------------------------
*/
Route::middleware('auth:sanctum')->group(function (): void {
    // Auth info & session management
    Route::get('/user', [AuthController::class, 'me']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);

    // User's own products (Merchant Dashboard)
    Route::get('/user/products', [ProductController::class, 'userProducts']);
    Route::get('/my-products', [ProductController::class, 'userProducts']);

    // Products Management (Create, Update, Delete)
    Route::post('/products', [ProductController::class, 'store']);
    Route::match(['put', 'patch'], '/products/{product}', [ProductController::class, 'update']);
    Route::delete('/products/{product}', [ProductController::class, 'destroy']);
});

/*
|--------------------------------------------------------------------------
| Customer Routes (/api/customer/*)
|--------------------------------------------------------------------------
*/
Route::prefix('customer')
    ->name('customer.')
    ->group(base_path('routes/customer.php'));

/*
|--------------------------------------------------------------------------
| Admin Routes (/api/admin/*)
|--------------------------------------------------------------------------
*/
Route::prefix('admin')
    ->name('admin.')
    ->group(base_path('routes/admin.php'));

/*
|--------------------------------------------------------------------------
| Vendor Routes (/api/vendor/*)
|--------------------------------------------------------------------------
*/
Route::prefix('vendor')
    ->name('vendor.')
    ->group(base_path('routes/vendor.php'));
