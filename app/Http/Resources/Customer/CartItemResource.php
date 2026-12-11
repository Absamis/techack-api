<?php

namespace App\Http\Resources\Customer;

use App\Models\CartItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CartItem
 */
class CartItemResource extends JsonResource
{
    /**
     * Transform the cart item into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $product = $this->product;
        $unitPrice = $product !== null ? (float) $product->price : 0.0;
        $isAvailable = $product !== null && $product->is_active && $product->stock >= $this->quantity;

        return [
            'id' => $this->id,
            'product_id' => $this->product_id,
            'quantity' => $this->quantity,
            'unit_price' => $unitPrice,
            'line_subtotal' => round($unitPrice * $this->quantity, 2),
            'is_available' => $isAvailable,
            'stock_available' => $product?->stock ?? 0,
            'product' => $product !== null ? [
                'id' => $product->id,
                'name' => $product->name,
                'slug' => $product->slug,
                'price' => $unitPrice,
                'compare_at_price' => $product->compare_at_price !== null ? (float) $product->compare_at_price : null,
                'stock' => $product->stock,
                'image_url' => $product->image_url,
                'is_active' => (bool) $product->is_active,
                'vendor' => $product->vendor !== null ? [
                    'id' => $product->vendor->id,
                    'store_name' => $product->vendor->store_name,
                    'slug' => $product->vendor->slug,
                ] : null,
            ] : null,
        ];
    }
}
