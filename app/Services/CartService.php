<?php

namespace App\Services;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CartService
{
    /**
     * Resolve an existing cart for the authenticated user or guest token.
     */
    public function resolveCart(?User $user, ?string $cartToken, bool $createIfMissing = true): ?Cart
    {
        if ($user !== null) {
            $userCart = Cart::query()->firstOrCreate(['user_id' => $user->id]);

            if ($cartToken !== null && $cartToken !== '') {
                $this->mergeGuestCart($user, $cartToken);
            }

            return $this->loadCart($userCart);
        }

        if ($cartToken !== null && $cartToken !== '') {
            $guestCart = Cart::query()
                ->where('cart_token', $cartToken)
                ->whereNull('user_id')
                ->first();

            if ($guestCart !== null) {
                return $this->loadCart($guestCart);
            }
        }

        if (! $createIfMissing) {
            return null;
        }

        $guestCart = Cart::query()->create([
            'cart_token' => Cart::generateToken(),
        ]);

        return $this->loadCart($guestCart);
    }

    /**
     * Merge a guest cart into an authenticated user's cart, clamping quantities to available stock.
     */
    public function mergeGuestCart(User $user, ?string $cartToken): Cart
    {
        $userCart = Cart::query()->firstOrCreate(['user_id' => $user->id]);

        if ($cartToken === null || $cartToken === '') {
            return $this->loadCart($userCart);
        }

        $guestCart = Cart::query()
            ->with('items.product')
            ->where('cart_token', $cartToken)
            ->whereNull('user_id')
            ->first();

        if ($guestCart === null) {
            return $this->loadCart($userCart);
        }

        DB::transaction(function () use ($userCart, $guestCart): void {
            foreach ($guestCart->items as $guestItem) {
                $product = $guestItem->product;

                if ($product === null || ! $product->is_active || $product->stock <= 0) {
                    continue;
                }

                $existing = CartItem::query()
                    ->where('cart_id', $userCart->id)
                    ->where('product_id', $product->id)
                    ->first();

                $combinedQuantity = ($existing?->quantity ?? 0) + $guestItem->quantity;
                $clampedQuantity = min($combinedQuantity, $product->stock);

                if ($existing !== null) {
                    $existing->update(['quantity' => $clampedQuantity]);
                } else {
                    CartItem::query()->create([
                        'cart_id' => $userCart->id,
                        'product_id' => $product->id,
                        'quantity' => $clampedQuantity,
                    ]);
                }
            }

            $guestCart->delete();
        });

        return $this->loadCart($userCart->fresh());
    }

    /**
     * Add a product to the cart or increment its quantity after verifying stock.
     *
     * @throws ValidationException
     */
    public function addItem(Cart $cart, int $productId, int $quantity): Cart
    {
        $product = Product::query()->find($productId);

        if ($product === null || ! $product->is_active) {
            throw ValidationException::withMessages([
                'product_id' => ['This product is currently unavailable.'],
            ]);
        }

        $existingItem = CartItem::query()
            ->where('cart_id', $cart->id)
            ->where('product_id', $product->id)
            ->first();

        $targetQuantity = ($existingItem?->quantity ?? 0) + $quantity;

        if ($targetQuantity > $product->stock) {
            throw ValidationException::withMessages([
                'quantity' => ["Requested quantity exceeds available stock ({$product->stock} available)."],
            ]);
        }

        if ($existingItem !== null) {
            $existingItem->update(['quantity' => $targetQuantity]);
        } else {
            CartItem::query()->create([
                'cart_id' => $cart->id,
                'product_id' => $product->id,
                'quantity' => $targetQuantity,
            ]);
        }

        return $this->loadCart($cart->fresh());
    }

    /**
     * Set the exact quantity for a cart item (or remove it when quantity is zero).
     *
     * @throws ValidationException
     */
    public function updateItemQuantity(Cart $cart, CartItem $item, int $quantity): Cart
    {
        if ($quantity <= 0) {
            $item->delete();

            return $this->loadCart($cart->fresh());
        }

        $product = $item->product;

        if ($product === null || ! $product->is_active) {
            throw ValidationException::withMessages([
                'product_id' => ['This product is currently unavailable.'],
            ]);
        }

        if ($quantity > $product->stock) {
            throw ValidationException::withMessages([
                'quantity' => ["Requested quantity exceeds available stock ({$product->stock} available)."],
            ]);
        }

        $item->update(['quantity' => $quantity]);

        return $this->loadCart($cart->fresh());
    }

    /**
     * Remove a single item from the cart.
     */
    public function removeItem(Cart $cart, CartItem $item): Cart
    {
        $item->delete();

        return $this->loadCart($cart->fresh());
    }

    /**
     * Remove all items from the cart.
     */
    public function clearCart(Cart $cart): Cart
    {
        $cart->items()->delete();

        return $this->loadCart($cart->fresh());
    }

    /**
     * Eager-load cart items, products, and vendors consistently.
     */
    public function loadCart(Cart $cart): Cart
    {
        return $cart->load([
            'items' => fn ($query) => $query->orderBy('id'),
            'items.product.vendor:id,store_name,slug',
        ]);
    }
}
