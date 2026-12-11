<?php

namespace App\Http\Controllers\Api\Vendor;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Vendor\UpdateVendorOrderStatusRequest;
use App\Http\Requests\Vendor\VendorOrderIndexRequest;
use App\Http\Resources\Vendor\VendorOrderResource;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\VendorOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class VendorOrderController extends Controller
{
    public function __construct(public VendorOrderService $orderService) {}

    /**
     * Display a paginated, filterable list of orders containing the vendor's items.
     */
    public function index(VendorOrderIndexRequest $request): AnonymousResourceCollection
    {
        $vendor = $request->user()->vendor;
        $orders = $this->orderService->listVendorOrders($vendor, $request->validated());

        return VendorOrderResource::collection($orders);
    }

    /**
     * Display a specific order scoped to the authenticated vendor's items.
     */
    public function show(Request $request, Order $order): JsonResponse
    {
        if ($request->user()->cannot('viewForVendor', $order)) {
            return $this->forbiddenResponse('You are not authorized to view this order.');
        }

        $vendor = $request->user()->vendor;

        return response()->json([
            'data' => new VendorOrderResource($this->orderService->loadVendorOrder($vendor, $order)),
        ], Response::HTTP_OK);
    }

    /**
     * Update fulfillment status for the authenticated vendor's items in an order.
     */
    public function updateStatus(UpdateVendorOrderStatusRequest $request, Order $order): JsonResponse
    {
        if ($request->user()->cannot('manageForVendor', $order)) {
            return $this->forbiddenResponse('You are not authorized to update this order.');
        }

        $validated = $request->validated();
        $vendor = $request->user()->vendor;
        $nextStatus = OrderStatus::from($validated['status']);

        $updatedOrder = $this->orderService->updateFulfillmentStatus(
            vendor: $vendor,
            order: $order,
            nextStatus: $nextStatus,
            payload: $validated,
        );

        return response()->json([
            'message' => 'Order fulfillment status updated successfully.',
            'order' => new VendorOrderResource($updatedOrder),
        ], Response::HTTP_OK);
    }

    /**
     * Update fulfillment status for a single vendor-owned item within an order.
     */
    public function updateItemStatus(
        UpdateVendorOrderStatusRequest $request,
        Order $order,
        OrderItem $orderItem
    ): JsonResponse {
        if ($orderItem->order_id !== $order->id) {
            return response()->json([
                'message' => 'Order item does not belong to the specified order.',
            ], Response::HTTP_NOT_FOUND);
        }

        $vendor = $request->user()->vendor;

        if ($orderItem->vendor_id !== $vendor->id) {
            return $this->forbiddenResponse('You are not authorized to update this order item.');
        }

        $validated = $request->validated();
        $nextStatus = OrderStatus::from($validated['status']);

        $updatedOrder = $this->orderService->updateFulfillmentStatus(
            vendor: $vendor,
            order: $order,
            nextStatus: $nextStatus,
            payload: $validated,
            specificItem: $orderItem,
        );

        return response()->json([
            'message' => 'Order item fulfillment status updated successfully.',
            'order' => new VendorOrderResource($updatedOrder),
        ], Response::HTTP_OK);
    }

    /**
     * Build a consistent 403 forbidden response.
     */
    protected function forbiddenResponse(string $message): JsonResponse
    {
        return response()->json([
            'message' => $message,
        ], Response::HTTP_FORBIDDEN);
    }
}
