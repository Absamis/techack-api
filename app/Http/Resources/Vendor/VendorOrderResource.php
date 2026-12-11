<?php

namespace App\Http\Resources\Vendor;

use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Order
 */
class VendorOrderResource extends JsonResource
{
    /**
     * Transform the resource into an array scoped to the authenticated vendor's items.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $vendorId = $request->user()?->vendor?->id;
        $vendorItems = $this->items
            ->when($vendorId !== null, fn ($items) => $items->where('vendor_id', $vendorId))
            ->values();

        return [
            'id' => $this->id,
            'order_number' => $this->order_number,
            'status' => $this->status->value,
            'payment_status' => $this->payment_status->value,
            'customer' => [
                'name' => $this->customer_name,
                'email' => $this->customer_email,
                'phone' => $this->customer_phone,
            ],
            'shipping_address' => [
                'address' => $this->shipping_address,
                'city' => $this->shipping_city,
                'state' => $this->shipping_state,
                'country' => $this->shipping_country,
            ],
            'vendor_subtotal' => round((float) $vendorItems->sum('subtotal'), 2),
            'vendor_items_count' => (int) $vendorItems->sum('quantity'),
            'fulfillment_statuses' => $vendorItems
                ->map(fn (OrderItem $item): string => $item->fulfillment_status->value)
                ->unique()
                ->values()
                ->all(),
            'notes' => $this->notes,
            'items' => VendorOrderItemResource::collection($vendorItems),
            'placed_at' => ($this->placed_at ?? $this->created_at)?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
