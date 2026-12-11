<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\AddCartItemRequest;
use App\Http\Requests\Customer\MergeCartRequest;
use App\Http\Requests\Customer\UpdateCartItemRequest;
use App\Http\Resources\Customer\CartResource;
use App\Models\Cart;
use App\Models\CartItem;
use App\Services\CartService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CartController extends Controller
{
    public function __construct(public CartService $cartService) {}

    /**
     * Retrieve the current guest or authenticated customer cart.
     */
    public function show(Request $request): JsonResponse
    {
        $cart = $this->cartService->resolveCart(
            user: $request->user('sanctum'),
            cartToken: $this->extractCartToken($request),
            createIfMissing: true,
        );

        return $this->cartResponse($cart);
    }

    /**
     * Add a product to the cart (or increment quantity).
     */
    public function addItem(AddCartItemRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $cart = $this->cartService->resolveCart(
            user: $request->user('sanctum'),
            cartToken: $this->extractCartToken($request),
            createIfMissing: true,
        );

        $updatedCart = $this->cartService->addItem(
            cart: $cart,
            productId: (int) $validated['product_id'],
            quantity: (int) ($validated['quantity'] ?? 1),
        );

        return $this->cartResponse($updatedCart, 'Item added to cart.');
    }

    /**
     * Update the quantity of an existing cart item (or remove when quantity is zero).
     */
    public function updateItem(UpdateCartItemRequest $request, CartItem $cartItem): JsonResponse
    {
        $cart = $this->cartService->resolveCart(
            user: $request->user('sanctum'),
            cartToken: $this->extractCartToken($request),
            createIfMissing: false,
        );

        if ($cart === null || $cartItem->cart_id !== $cart->id) {
            return response()->json([
                'message' => 'You are not authorized to modify this cart item.',
            ], Response::HTTP_FORBIDDEN);
        }

        $updatedCart = $this->cartService->updateItemQuantity(
            cart: $cart,
            item: $cartItem,
            quantity: (int) $request->validated('quantity'),
        );

        return $this->cartResponse($updatedCart, 'Cart updated.');
    }

    /**
     * Remove a specific item from the cart.
     */
    public function removeItem(Request $request, CartItem $cartItem): JsonResponse
    {
        $cart = $this->cartService->resolveCart(
            user: $request->user('sanctum'),
            cartToken: $this->extractCartToken($request),
            createIfMissing: false,
        );

        if ($cart === null || $cartItem->cart_id !== $cart->id) {
            return response()->json([
                'message' => 'You are not authorized to remove this cart item.',
            ], Response::HTTP_FORBIDDEN);
        }

        $updatedCart = $this->cartService->removeItem($cart, $cartItem);

        return $this->cartResponse($updatedCart, 'Item removed from cart.');
    }

    /**
     * Remove all items from the cart.
     */
    public function clear(Request $request): JsonResponse
    {
        $cart = $this->cartService->resolveCart(
            user: $request->user('sanctum'),
            cartToken: $this->extractCartToken($request),
            createIfMissing: true,
        );

        $updatedCart = $this->cartService->clearCart($cart);

        return $this->cartResponse($updatedCart, 'Cart cleared.');
    }

    /**
     * Explicitly merge a guest cart token into the authenticated user's cart.
     */
    public function merge(MergeCartRequest $request): JsonResponse
    {
        $cart = $this->cartService->mergeGuestCart(
            user: $request->user(),
            cartToken: $this->extractCartToken($request),
        );

        return $this->cartResponse($cart, 'Cart merged successfully.');
    }

    /**
     * Extract the guest cart token from header or request input.
     */
    private function extractCartToken(Request $request): ?string
    {
        $token = $request->header('X-Cart-Token') ?? $request->input('cart_token');

        return is_string($token) && $token !== '' ? $token : null;
    }

    /**
     * Build a consistent JSON response for cart state and expose X-Cart-Token when present.
     */
    private function cartResponse(Cart $cart, ?string $message = null): JsonResponse
    {
        $payload = ['cart' => new CartResource($cart)];

        if ($message !== null) {
            $payload = ['message' => $message] + $payload;
        }

        $response = response()->json($payload, Response::HTTP_OK);

        if ($cart->cart_token !== null) {
            $response->header('X-Cart-Token', $cart->cart_token);
        }

        return $response;
    }
}
