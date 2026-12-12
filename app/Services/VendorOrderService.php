<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Vendor;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VendorOrderService
{
    /**
     * List orders containing items belonging to the given vendor.
     *
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Order>
     */
    public function listVendorOrders(Vendor $vendor, array $filters): LengthAwarePaginator
    {
        $query = Order::query()
            ->whereHas('items', fn (Builder $q) => $q->where('vendor_id', $vendor->id))
            ->with([
                'items' => fn ($q) => $q->where('vendor_id', $vendor->id)->orderBy('id'),
                'logisticsErrands' => fn ($q) => $q->where('vendor_id', $vendor->id)->latest(),
            ]);

        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function (Builder $q) use ($search): void {
                $q->where('order_number', 'like', "%{$search}%")
                    ->orWhere('customer_name', 'like', "%{$search}%")
                    ->orWhere('customer_email', 'like', "%{$search}%");
            });
        }

        if (! empty($filters['status'])) {
            $status = $filters['status'];
            $query->whereHas('items', function (Builder $q) use ($vendor, $status): void {
                $q->where('vendor_id', $vendor->id)
                    ->where('fulfillment_status', $status);
            });
        }

        if (! empty($filters['payment_status'])) {
            $query->where('payment_status', $filters['payment_status']);
        }

        if (! empty($filters['date_from'])) {
            $from = Carbon::parse($filters['date_from'])->startOfDay()->toDateTimeString();
            $query->whereRaw('COALESCE(placed_at, created_at) >= ?', [$from]);
        }

        if (! empty($filters['date_to'])) {
            $to = Carbon::parse($filters['date_to'])->endOfDay()->toDateTimeString();
            $query->whereRaw('COALESCE(placed_at, created_at) <= ?', [$to]);
        }

        $sortBy = $filters['sort_by'] ?? 'placed_at';
        $sortOrder = $filters['sort_order'] ?? 'desc';

        if ($sortBy === 'placed_at') {
            $direction = strtoupper($sortOrder) === 'ASC' ? 'ASC' : 'DESC';
            $query->orderByRaw("COALESCE(placed_at, created_at) {$direction}");
        } else {
            $query->orderBy($sortBy, $sortOrder);
        }

        $perPage = (int) ($filters['per_page'] ?? 15);

        return $query->paginate($perPage);
    }

    /**
     * Load a single order with only the given vendor's items.
     */
    public function loadVendorOrder(Vendor $vendor, Order $order): Order
    {
        return $order->load([
            'items' => fn ($q) => $q->where('vendor_id', $vendor->id)->orderBy('id'),
            'logisticsErrands' => fn ($q) => $q->where('vendor_id', $vendor->id)->latest(),
        ]);
    }

    /**
     * Transition fulfillment status for a vendor's order items within an order.
     *
     * @param  array<string, mixed>  $payload
     *
     * @throws ValidationException
     */
    public function updateFulfillmentStatus(
        Vendor $vendor,
        Order $order,
        OrderStatus $nextStatus,
        array $payload = [],
        ?OrderItem $specificItem = null
    ): Order {
        return DB::transaction(function () use ($vendor, $order, $nextStatus, $payload, $specificItem): Order {
            $targetItems = $this->resolveTargetItems($vendor, $order, $payload, $specificItem);

            $this->assertValidTransitions($targetItems, $nextStatus);

            foreach ($targetItems as $item) {
                $this->applyItemTransition($item, $nextStatus, $payload);
            }

            $this->synchronizeParentOrderStatus($order);

            return $this->loadVendorOrder($vendor, $order->fresh());
        });
    }

    /**
     * Resolve and lock the vendor's order items targeted by the status update.
     *
     * @param  array<string, mixed>  $payload
     * @return Collection<int, OrderItem>
     *
     * @throws ValidationException
     */
    private function resolveTargetItems(
        Vendor $vendor,
        Order $order,
        array $payload,
        ?OrderItem $specificItem
    ): Collection {
        if ($specificItem !== null) {
            /** @var OrderItem $lockedItem */
            $lockedItem = OrderItem::query()
                ->where('id', $specificItem->id)
                ->where('order_id', $order->id)
                ->where('vendor_id', $vendor->id)
                ->lockForUpdate()
                ->firstOrFail();

            return collect([$lockedItem]);
        }

        $requestedItemIds = $payload['item_ids'] ?? null;

        $query = OrderItem::query()
            ->where('order_id', $order->id)
            ->where('vendor_id', $vendor->id)
            ->lockForUpdate();

        if (is_array($requestedItemIds)) {
            $query->whereIn('id', $requestedItemIds);
        }

        $items = $query->get();

        if (is_array($requestedItemIds) && $items->count() !== count($requestedItemIds)) {
            throw ValidationException::withMessages([
                'item_ids' => ['One or more specified order items do not belong to your store for this order.'],
            ]);
        }

        if ($items->isEmpty()) {
            throw ValidationException::withMessages([
                'order' => ['No order items belonging to your store were found for this order.'],
            ]);
        }

        return $items;
    }

    /**
     * Ensure every targeted order item can transition to the requested status.
     *
     * @param  Collection<int, OrderItem>  $items
     *
     * @throws ValidationException
     */
    private function assertValidTransitions(Collection $items, OrderStatus $nextStatus): void
    {
        foreach ($items as $item) {
            if (! $item->fulfillment_status->canTransitionTo($nextStatus)) {
                throw ValidationException::withMessages([
                    'status' => [
                        "Cannot transition item #{$item->id} ({$item->product_name}) from '{$item->fulfillment_status->value}' to '{$nextStatus->value}'.",
                    ],
                ]);
            }
        }
    }

    /**
     * Apply status, timestamps, metadata, and inventory restoration to a single order item.
     *
     * @param  array<string, mixed>  $payload
     */
    private function applyItemTransition(OrderItem $item, OrderStatus $nextStatus, array $payload): void
    {
        $updates = [
            'fulfillment_status' => $nextStatus,
        ];

        if ($nextStatus === OrderStatus::Shipped) {
            $updates['shipped_at'] = $item->shipped_at ?? now();
            if (! empty($payload['tracking_number'])) {
                $updates['tracking_number'] = $payload['tracking_number'];
            }
            if (! empty($payload['carrier'])) {
                $updates['carrier'] = $payload['carrier'];
            }
        }

        if ($nextStatus === OrderStatus::Delivered) {
            $updates['shipped_at'] = $item->shipped_at ?? now();
            $updates['delivered_at'] = $item->delivered_at ?? now();
        }

        if ($nextStatus === OrderStatus::Cancelled) {
            $updates['cancelled_at'] = $item->cancelled_at ?? now();
            if (! empty($payload['cancellation_reason'])) {
                $updates['cancellation_reason'] = $payload['cancellation_reason'];
            }

            if ($item->product_id !== null) {
                Product::query()
                    ->where('id', $item->product_id)
                    ->increment('stock', $item->quantity);
            }
        }

        $item->update($updates);
    }

    /**
     * Recompute the parent order status across all items (including multi-vendor items).
     */
    private function synchronizeParentOrderStatus(Order $order): void
    {
        $statuses = $order->items()
            ->pluck('fulfillment_status')
            ->map(fn ($status): OrderStatus => $status instanceof OrderStatus ? $status : OrderStatus::from((string) $status));

        if ($statuses->isEmpty()) {
            return;
        }

        $aggregate = $this->resolveAggregateOrderStatus($statuses);

        if ($order->status !== $aggregate) {
            $order->update(['status' => $aggregate]);
        }
    }

    /**
     * Derive the aggregate order status from all line-item fulfillment statuses.
     *
     * @param  Collection<int, OrderStatus>  $statuses
     */
    private function resolveAggregateOrderStatus(Collection $statuses): OrderStatus
    {
        $activeStatuses = $statuses->reject(
            fn (OrderStatus $status): bool => in_array($status, [OrderStatus::Cancelled, OrderStatus::Refunded], true)
        );

        if ($activeStatuses->isEmpty()) {
            return $statuses->contains(OrderStatus::Refunded)
                ? OrderStatus::Refunded
                : OrderStatus::Cancelled;
        }

        if ($activeStatuses->every(fn (OrderStatus $status): bool => $status === OrderStatus::Delivered)) {
            return OrderStatus::Delivered;
        }

        if ($activeStatuses->every(
            fn (OrderStatus $status): bool => in_array($status, [OrderStatus::Shipped, OrderStatus::Delivered], true)
        )) {
            return OrderStatus::Shipped;
        }

        if ($activeStatuses->contains(
            fn (OrderStatus $status): bool => in_array($status, [OrderStatus::Processing, OrderStatus::Shipped, OrderStatus::Delivered], true)
        )) {
            return OrderStatus::Processing;
        }

        if ($activeStatuses->contains(OrderStatus::Confirmed)) {
            return OrderStatus::Confirmed;
        }

        return OrderStatus::Pending;
    }
}
