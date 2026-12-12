<?php

namespace App\Models;

use App\Enums\VendorStatus;
use Database\Factories\VendorFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable([
    'user_id',
    'store_name',
    'slug',
    'description',
    'business_email',
    'business_phone',
    'address',
    'city',
    'state',
    'country',
    'peearns_location_id',
    'peearns_location_name',
    'logo_url',
    'banner_url',
    'status',
    'rejection_reason',
    'approved_at',
    'payout_details',
])]
#[Hidden(['payout_details'])]
class Vendor extends Model
{
    /** @use HasFactory<VendorFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => VendorStatus::class,
            'peearns_location_id' => 'integer',
            'approved_at' => 'datetime',
            'payout_details' => 'encrypted:array',
        ];
    }

    /**
     * Get the user account that owns this vendor profile.
     *
     * @return BelongsTo<User, self>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the products owned by this vendor.
     *
     * @return HasMany<Product, self>
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /**
     * Get the order items belonging to this vendor.
     *
     * @return HasMany<OrderItem, self>
     */
    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * Get the Peearns logistics errands initiated by or for this vendor.
     *
     * @return HasMany<LogisticsErrand, self>
     */
    public function logisticsErrands(): HasMany
    {
        return $this->hasMany(LogisticsErrand::class);
    }

    /**
     * Determine whether the vendor account is approved.
     */
    public function isApproved(): bool
    {
        return $this->status === VendorStatus::Approved;
    }

    /**
     * Determine whether the vendor account is pending approval.
     */
    public function isPending(): bool
    {
        return $this->status === VendorStatus::Pending;
    }

    /**
     * Determine whether the vendor account is suspended.
     */
    public function isSuspended(): bool
    {
        return $this->status === VendorStatus::Suspended;
    }

    /**
     * Determine whether the vendor account was rejected.
     */
    public function isRejected(): bool
    {
        return $this->status === VendorStatus::Rejected;
    }

    /**
     * Build a structured error payload describing why a non-approved vendor cannot proceed.
     *
     * @return array{message: string, status: string, rejection_reason?: string}
     */
    public function unapprovedPayload(): array
    {
        $payload = [
            'message' => $this->status->denialMessage(),
            'status' => $this->status->value,
        ];

        if ($this->isRejected() && $this->rejection_reason !== null) {
            $payload['rejection_reason'] = $this->rejection_reason;
        }

        return $payload;
    }

    /**
     * Generate a unique slug for a store name.
     */
    public static function generateUniqueSlug(string $storeName, ?int $ignoreId = null): string
    {
        $baseSlug = Str::slug($storeName);

        if ($baseSlug === '') {
            $baseSlug = 'vendor';
        }

        $slug = $baseSlug;
        $counter = 1;

        while (
            static::query()
                ->where('slug', $slug)
                ->when($ignoreId !== null, fn ($query) => $query->where('id', '!=', $ignoreId))
                ->exists()
        ) {
            $slug = "{$baseSlug}-{$counter}";
            $counter++;
        }

        return $slug;
    }
}
