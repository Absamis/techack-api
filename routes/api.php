<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CartController;
use App\Http\Controllers\Api\CheckoutController;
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
