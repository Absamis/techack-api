<?php

namespace App\Http\Resources\Admin;

use App\Http\Resources\UserResource;
use App\Http\Resources\Vendor\VendorPayoutResource;
use App\Models\Vendor;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Vendor
 */
class AdminVendorResource extends JsonResource
{
    /**
     * Transform the vendor into a detailed admin-facing array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'store_name' => $this->store_name,
            'slug' => $this->slug,
            'description' => $this->description,
            'business_email' => $this->business_email,
            'business_phone' => $this->business_phone,
            'address' => $this->address,
            'city' => $this->city,
            'state' => $this->state,
            'country' => $this->country,
            'logo_url' => $this->logo_url,
            'banner_url' => $this->banner_url,
            'status' => $this->status?->value,
            'rejection_reason' => $this->rejection_reason,
            'approved_at' => $this->approved_at?->toISOString(),
            'products_count' => $this->whenCounted('products'),
            'order_items_count' => $this->whenCounted('orderItems'),
            'owner' => new UserResource($this->whenLoaded('user')),
            'payout' => new VendorPayoutResource($this->resource),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
