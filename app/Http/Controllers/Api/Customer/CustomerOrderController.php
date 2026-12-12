<?php

namespace App\Http\Controllers\Api\Customer;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\CustomerOrderIndexRequest;
use App\Http\Requests\Customer\PayCustomerOrderRequest;
use App\Http\Resources\Customer\CustomerOrderResource;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class CustomerOrderController extends Controller
{
    /**
     * List orders belonging to the authenticated customer.
     */
    public function index(CustomerOrderIndexRequest $request): AnonymousResourceCollection
    {
        $validated = $request->validated();

        $query = $request->user()
            ->orders()
            ->with(['items.vendor:id,store_name,slug', 'logisticsErrands.vendor:id,store_name,slug'])
            ->orderByRaw('COALESCE(placed_at, created_at) DESC');

        if (! empty($validated['search'])) {
            $search = $validated['search'];
            $query->where('order_number', 'like', "%{$search}%");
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
     * Display a specific order belonging to the authenticated customer.
     */
    public function show(Request $request, Order $order): JsonResponse
    {
        if ($request->user()->cannot('viewForCustomer', $order)) {
            return response()->json([
                'message' => 'You are not authorized to view this order.',
            ], Response::HTTP_FORBIDDEN);
        }

        return response()->json([
            'data' => new CustomerOrderResource($order->load(['items.vendor:id,store_name,slug', 'logisticsErrands.vendor:id,store_name,slug'])),
        ], Response::HTTP_OK);
    }

    /**
     * Complete payment for a pending customer order.
     */
    public function pay(PayCustomerOrderRequest $request, Order $order): JsonResponse
    {
        if ($request->user()->cannot('manageForCustomer', $order)) {
            return response()->json([
                'message' => 'You are not authorized to pay for this order.',
            ], Response::HTTP_FORBIDDEN);
        }

        $validated = $request->validated();

        $updatedOrder = DB::transaction(function () use ($order, $validated): Order {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (in_array($lockedOrder->status, [OrderStatus::Cancelled, OrderStatus::Refunded], true)) {
                throw ValidationException::withMessages([
                    'order' => ['Cannot pay for a cancelled or refunded order.'],
                ]);
            }

            if ($lockedOrder->payment_status === PaymentStatus::Paid) {
                throw ValidationException::withMessages([
                    'order' => ['This order has already been paid.'],
                ]);
            }

            $lockedOrder->update([
                'payment_status' => PaymentStatus::Paid,
                'payment_method' => $validated['payment_method'] ?? $lockedOrder->payment_method ?? 'card',
                'payment_reference' => $validated['payment_reference'] ?? 'PAY-'.strtoupper(Str::random(12)),
                'paid_at' => now(),
            ]);

            return $lockedOrder->fresh('items.vendor:id,store_name,slug');
        });

        return response()->json([
            'message' => 'Payment completed successfully.',
            'order' => new CustomerOrderResource($updatedOrder),
        ], Response::HTTP_OK);
    }

    /**
     * Cancel a customer order if no items have shipped or been delivered, restoring stock.
     */
    public function cancel(Request $request, Order $order): JsonResponse
    {
        if ($request->user()->cannot('manageForCustomer', $order)) {
            return response()->json([
                'message' => 'You are not authorized to cancel this order.',
            ], Response::HTTP_FORBIDDEN);
        }

        $updatedOrder = DB::transaction(function () use ($order): Order {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()
                ->with('items')
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($lockedOrder->status, [OrderStatus::Pending, OrderStatus::Confirmed], true)) {
                throw ValidationException::withMessages([
                    'order' => ['This order can no longer be cancelled.'],
                ]);
            }

            $hasShippedItems = $lockedOrder->items->contains(
                fn ($item): bool => in_array($item->fulfillment_status, [OrderStatus::Shipped, OrderStatus::Delivered], true)
            );

            if ($hasShippedItems) {
                throw ValidationException::withMessages([
                    'order' => ['Cannot cancel an order that already has shipped or delivered items.'],
                ]);
            }

            foreach ($lockedOrder->items as $item) {
                if ($item->fulfillment_status === OrderStatus::Cancelled) {
                    continue;
                }

                $item->update([
                    'fulfillment_status' => OrderStatus::Cancelled,
                    'cancelled_at' => now(),
                    'cancellation_reason' => 'Cancelled by customer.',
                ]);

                if ($item->product_id !== null) {
                    Product::query()
                        ->where('id', $item->product_id)
                        ->increment('stock', $item->quantity);
                }
            }

            $lockedOrder->update([
                'status' => OrderStatus::Cancelled,
                'payment_status' => $lockedOrder->payment_status === PaymentStatus::Paid
                    ? PaymentStatus::Refunded
                    : $lockedOrder->payment_status,
            ]);

            return $lockedOrder->fresh('items.vendor:id,store_name,slug');
        });

        return response()->json([
            'message' => 'Order cancelled successfully.',
            'order' => new CustomerOrderResource($updatedOrder),
        ], Response::HTTP_OK);
    }
}
