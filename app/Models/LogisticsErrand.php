<?php

namespace App\Models;

use App\Enums\ErrandStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'user_id',
    'vendor_id',
    'order_id',
    'errand_id',
    'peearns_internal_id',
    'reference',
    'idempotency_key',
    'from_location_id',
    'from_location_name',
    'to_location_id',
    'to_location_name',
    'description',
    'note',
    'service_amount',
    'amount_charge',
    'total_amount',
    'topup_amount',
    'status',
    'payment_status',
    'payment_reference',
    'payment_url',
    'completion_code',
    'assigned_runner_request_id',
    'runner_details',
    'runner_requests',
    'raw_payload',
    'cancellation_reason',
    'confirmed_at',
    'assigned_at',
    'started_at',
    'completed_at',
    'canceled_at',
])]
#[Hidden(['raw_payload'])]
class LogisticsErrand extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'from_location_id' => 'integer',
            'to_location_id' => 'integer',
            'service_amount' => 'decimal:2',
            'amount_charge' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'topup_amount' => 'decimal:2',
            'status' => ErrandStatus::class,
            'assigned_runner_request_id' => 'integer',
            'runner_details' => 'array',
            'runner_requests' => 'array',
            'raw_payload' => 'array',
            'confirmed_at' => 'datetime',
            'assigned_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'canceled_at' => 'datetime',
        ];
    }

    /**
     * Get the user that initiated this errand.
     *
     * @return BelongsTo<User, self>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the vendor associated with this errand, if any.
     *
     * @return BelongsTo<Vendor, self>
     */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /**
     * Get the marketplace order associated with this errand, if any.
     *
     * @return BelongsTo<Order, self>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * Get the recorded lifecycle and webhook events for this errand.
     *
     * @return HasMany<LogisticsEvent, self>
     */
    public function events(): HasMany
    {
        return $this->hasMany(LogisticsEvent::class)->latest('occurred_at');
    }

    /**
     * Retrieve the model for a bound value (resolves by ID, Peearns errand_id, or reference).
     *
     * @param  mixed  $value
     * @param  string|null  $field
     */
    public function resolveRouteBinding($value, $field = null): ?Model
    {
        return $this->where('id', $value)
            ->orWhere('errand_id', $value)
            ->orWhere('reference', $value)
            ->first();
    }
}
