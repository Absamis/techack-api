<?php

namespace App\Http\Resources\Admin;

use App\Http\Resources\Customer\CustomerOrderResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class AdminCustomerResource extends JsonResource
{
    /**
     * Transform the customer into an admin-facing array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'role' => $this->role?->value,
            'is_active' => (bool) ($this->is_active ?? true),
            'orders_count' => $this->whenCounted('orders'),
            'total_spent' => isset($this->orders_sum_total) ? round((float) $this->orders_sum_total, 2) : 0.0,
            'recent_orders' => CustomerOrderResource::collection($this->whenLoaded('orders')),
            'email_verified_at' => $this->email_verified_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
