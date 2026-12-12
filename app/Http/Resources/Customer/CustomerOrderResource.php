<?php

namespace App\Http\Resources\Customer;

use App\Http\Resources\LogisticsErrandResource;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Order
 */
class CustomerOrderResource extends JsonResource
{
    /**
     * Transform the customer-facing order into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'order_number' => $this->order_number,
            'status' => $this->status->value,
            'payment_status' => $this->payment_status->value,
            'payment_method' => $this->payment_method,
            'payment_reference' => $this->payment_reference,
            'paid_at' => $this->paid_at?->toISOString(),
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
                'peearns_location_id' => $this->peearns_location_id,
                'peearns_location_name' => $this->peearns_location_name,
            ],
            'subtotal' => (float) $this->subtotal,
            'shipping_fee' => (float) $this->shipping_fee,
            'discount_amount' => (float) $this->discount_amount,
            'total' => (float) $this->total,
            'notes' => $this->notes,
            'items' => CustomerOrderItemResource::collection($this->whenLoaded('items')),
            'logistics_errands' => LogisticsErrandResource::collection($this->whenLoaded('logisticsErrands')),
            'placed_at' => ($this->placed_at ?? $this->created_at)?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
