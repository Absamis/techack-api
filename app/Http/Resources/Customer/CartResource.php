<?php

namespace App\Http\Resources\Customer;

use App\Models\Cart;
use App\Models\CartItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Cart
 */
class CartResource extends JsonResource
{
    /**
     * Transform the cart into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $subtotal = $this->items->sum(function (CartItem $item): float {
            if ($item->product === null) {
                return 0.0;
            }

            return (float) $item->product->price * $item->quantity;
        });

        return [
            'id' => $this->id,
            'cart_token' => $this->cart_token,
            'items_count' => (int) $this->items->sum('quantity'),
            'subtotal' => round($subtotal, 2),
            'items' => CartItemResource::collection($this->items),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
