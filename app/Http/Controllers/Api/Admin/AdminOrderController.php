<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\CustomerOrderIndexRequest;
use App\Http\Resources\Customer\CustomerOrderResource;
use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class AdminOrderController extends Controller
{
    /**
     * List all orders across the platform.
     */
    public function index(CustomerOrderIndexRequest $request): AnonymousResourceCollection
    {
        $validated = $request->validated();

        $query = Order::query()
            ->with('items.vendor:id,store_name,slug')
            ->orderByRaw('COALESCE(placed_at, created_at) DESC');

        if (! empty($validated['search'])) {
            $search = $validated['search'];
            $query->where(function ($q) use ($search): void {
                $q->where('order_number', 'like', "%{$search}%")
                    ->orWhere('customer_name', 'like', "%{$search}%")
                    ->orWhere('customer_email', 'like', "%{$search}%");
            });
        }

        if (! empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        if (! empty($validated['payment_status'])) {
            $query->where('payment_status', $validated['payment_status']);
        }

        $perPage = (int) ($validated['per_page'] ?? 15);

        return CustomerOrderResource::collection($query->paginate($perPage));
    }

    /**
     * Show detailed information for any platform order.
     */
    public function show(Order $order): JsonResponse
    {
        return response()->json([
            'data' => new CustomerOrderResource($order->load('items.vendor:id,store_name,slug')),
        ], Response::HTTP_OK);
    }
}
