<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\CheckoutRequest;
use App\Http\Resources\Customer\CustomerOrderResource;
use App\Http\Resources\UserResource;
use App\Services\CheckoutService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class CheckoutController extends Controller
{
    public function __construct(public CheckoutService $checkoutService) {}

    /**
     * Place an order from the customer's cart, authenticating or registering the customer inline.
     */
    public function store(CheckoutRequest $request): JsonResponse
    {
        $cartToken = $request->header('X-Cart-Token') ?? $request->input('cart_token');
        $cartToken = is_string($cartToken) && $cartToken !== '' ? $cartToken : null;

        $result = $this->checkoutService->checkout(
            authenticatedUser: $request->user('sanctum'),
            payload: $request->validated(),
            cartToken: $cartToken,
        );

        $responsePayload = [
            'message' => 'Order placed successfully. Proceed to payment to complete your purchase.',
            'order' => new CustomerOrderResource($result['order']),
            'user' => new UserResource($result['user']),
        ];

        if ($result['access_token'] !== null) {
            $responsePayload['access_token'] = $result['access_token'];
            $responsePayload['token_type'] = 'Bearer';
        }

        return response()->json($responsePayload, Response::HTTP_CREATED);
    }
}
