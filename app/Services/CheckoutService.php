<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Enums\VendorStatus;
use App\Models\Cart;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CheckoutService
{
    public function __construct(public CartService $cartService) {}

    /**
     * Execute checkout atomically: resolve/create customer account, lock stock, create order, and clear cart.
     *
     * @param  array<string, mixed>  $payload
     * @return array{order: Order, user: User, access_token: ?string}
     *
     * @throws ValidationException
     */
    public function checkout(?User $authenticatedUser, array $payload, ?string $cartToken): array
    {
        return DB::transaction(function () use ($authenticatedUser, $payload, $cartToken): array {
            [$user, $accessToken] = $this->resolveCustomerAccount($authenticatedUser, $payload);

            $cart = $this->cartService->resolveCart($authenticatedUser, $cartToken, createIfMissing: false);
            if ($authenticatedUser === null && $cart !== null) {
                // Re-resolve merged cart under the newly authenticated/created customer if they also had an account cart
                $cart = $this->cartService->mergeGuestCart($user, $cart->cart_token);
            } elseif ($authenticatedUser === null && $cart === null) {
                $cart = $this->cartService->resolveCart($user, null, createIfMissing: false);
            }

            $requestedQuantities = $this->collectRequestedQuantities($cart, $payload);

            if ($requestedQuantities->isEmpty()) {
                throw ValidationException::withMessages([
                    'cart' => ['Your cart is empty. Add at least one item before checking out.'],
                ]);
            }

            $products = Product::query()
                ->with('vendor:id,status,store_name')
                ->whereIn('id', $requestedQuantities->keys()->all())
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $orderItemsData = [];
            $subtotal = 0.0;

            foreach ($requestedQuantities as $productId => $quantity) {
                /** @var Product|null $product */
                $product = $products->get($productId);

                if ($product === null || ! $product->is_active) {
                    throw ValidationException::withMessages([
                        'cart' => ['One or more items in your cart are no longer available.'],
                    ]);
                }

                if ($product->vendor_id === null || $product->vendor === null || $product->vendor->status !== VendorStatus::Approved) {
                    throw ValidationException::withMessages([
                        'cart' => ["Product '{$product->name}' is not available from an active vendor."],
                    ]);
                }

                if ($product->stock < $quantity) {
                    throw ValidationException::withMessages([
                        'cart' => ["Insufficient stock for '{$product->name}' ({$product->stock} available)."],
                    ]);
                }

                $unitPrice = (float) $product->price;
                $lineSubtotal = round($unitPrice * $quantity, 2);
                $subtotal += $lineSubtotal;

                $product->decrement('stock', $quantity);

                $orderItemsData[] = [
                    'vendor_id' => $product->vendor_id,
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'product_slug' => $product->slug,
                    'unit_price' => $unitPrice,
                    'quantity' => $quantity,
                    'subtotal' => $lineSubtotal,
                    'fulfillment_status' => OrderStatus::Pending,
                ];
            }

            $subtotal = round($subtotal, 2);
            $shippingFee = isset($payload['shipping_fee']) ? round((float) $payload['shipping_fee'], 2) : 0.0;
            $total = round($subtotal + $shippingFee, 2);

            $order = Order::query()->create([
                'order_number' => $this->generateUniqueOrderNumber(),
                'user_id' => $user->id,
                'customer_name' => $payload['customer_name'] ?? $user->name,
                'customer_email' => $payload['customer_email'] ?? $user->email,
                'customer_phone' => $payload['customer_phone'] ?? $user->phone,
                'shipping_address' => $payload['shipping_address'],
                'shipping_city' => $payload['shipping_city'],
                'shipping_state' => $payload['shipping_state'] ?? null,
                'shipping_country' => $payload['shipping_country'],
                'peearns_location_id' => isset($payload['peearns_location_id']) ? (int) $payload['peearns_location_id'] : null,
                'peearns_location_name' => $payload['peearns_location_name'] ?? null,
                'subtotal' => $subtotal,
                'shipping_fee' => $shippingFee,
                'discount_amount' => 0,
                'total' => $total,
                'status' => OrderStatus::Pending,
                'payment_status' => PaymentStatus::Pending,
                'payment_method' => $payload['payment_method'] ?? 'card',
                'notes' => $payload['notes'] ?? null,
                'placed_at' => now(),
            ]);

            foreach ($orderItemsData as $itemData) {
                $itemData['order_id'] = $order->id;
                OrderItem::query()->create($itemData);
            }

            if ($cart !== null && empty($payload['items'])) {
                $this->cartService->clearCart($cart);
            }

            return [
                'order' => $order->load('items.vendor:id,store_name,slug'),
                'user' => $user,
                'access_token' => $accessToken,
            ];
        });
    }

    /**
     * Resolve the authenticated user, authenticate an existing user by password, or register a new customer.
     *
     * @param  array<string, mixed>  $payload
     * @return array{0: User, 1: ?string}
     *
     * @throws ValidationException
     */
    private function resolveCustomerAccount(?User $authenticatedUser, array $payload): array
    {
        if ($authenticatedUser !== null) {
            if ($authenticatedUser->phone === null && ! empty($payload['customer_phone'])) {
                $authenticatedUser->update(['phone' => $payload['customer_phone']]);
            }

            return [$authenticatedUser, null];
        }

        $email = (string) $payload['customer_email'];
        $password = (string) $payload['password'];

        $existingUser = User::query()->where('email', $email)->first();

        if ($existingUser !== null) {
            if (! Hash::check($password, $existingUser->password)) {
                throw ValidationException::withMessages([
                    'password' => ['An account with this email already exists. Please enter the correct password to continue.'],
                ]);
            }

            if ($existingUser->is_active === false) {
                throw ValidationException::withMessages([
                    'customer_email' => ['This account has been suspended and cannot place orders.'],
                ]);
            }

            $token = $existingUser->createToken('checkout_auth_token')->plainTextToken;

            return [$existingUser, $token];
        }

        $newUser = User::query()->create([
            'name' => $payload['customer_name'],
            'email' => $email,
            'phone' => $payload['customer_phone'] ?? null,
            'role' => UserRole::Customer,
            'password' => Hash::make($password),
        ]);

        $token = $newUser->createToken('checkout_auth_token')->plainTextToken;

        return [$newUser, $token];
    }

    /**
     * Aggregate requested product quantities from explicit items payload or the resolved cart.
     *
     * @param  array<string, mixed>  $payload
     * @return Collection<int, int>
     */
    private function collectRequestedQuantities(?Cart $cart, array $payload): Collection
    {
        if (! empty($payload['items']) && is_array($payload['items'])) {
            $quantities = collect();

            foreach ($payload['items'] as $item) {
                $productId = (int) $item['product_id'];
                $quantities->put(
                    $productId,
                    ($quantities->get($productId, 0)) + (int) $item['quantity']
                );
            }

            return $quantities;
        }

        if ($cart === null) {
            return collect();
        }

        return $cart->items
            ->groupBy('product_id')
            ->map(fn (Collection $group): int => (int) $group->sum('quantity'));
    }

    /**
     * Generate a unique order number.
     */
    private function generateUniqueOrderNumber(): string
    {
        do {
            $number = 'ORD-'.now()->format('Ymd').'-'.strtoupper(Str::random(6));
        } while (Order::query()->where('order_number', $number)->exists());

        return $number;
    }
}
