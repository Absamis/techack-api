<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'order_number',
    'user_id',
    'customer_name',
    'customer_email',
    'customer_phone',
    'shipping_address',
    'shipping_city',
    'shipping_state',
    'shipping_country',
    'peearns_location_id',
    'peearns_location_name',
    'subtotal',
    'shipping_fee',
    'discount_amount',
    'total',
    'status',
    'payment_status',
    'payment_method',
    'payment_reference',
    'paid_at',
    'notes',
    'placed_at',
])]
class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'shipping_fee' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'total' => 'decimal:2',
            'status' => OrderStatus::class,
            'payment_status' => PaymentStatus::class,
            'peearns_location_id' => 'integer',
            'paid_at' => 'datetime',
            'placed_at' => 'datetime',
        ];
    }

    /**
     * Get the customer that placed the order.
     *
     * @return BelongsTo<User, self>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get all line items belonging to the order.
     *
     * @return HasMany<OrderItem, self>
     */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * Get the Peearns logistics errands associated with this order.
     *
     * @return HasMany<LogisticsErrand, self>
     */
    public function logisticsErrands(): HasMany
    {
        return $this->hasMany(LogisticsErrand::class);
    }

    /**
     * Retrieve the model for a bound value (resolves by ID or order number).
     *
     * @param  mixed  $value
     * @param  string|null  $field
     */
    public function resolveRouteBinding($value, $field = null): ?Model
    {
        return $this->where('id', $value)
            ->orWhere('order_number', $value)
            ->first();
    }
}
