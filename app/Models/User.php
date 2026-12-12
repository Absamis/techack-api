<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'role', 'phone', 'is_active', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'is_active' => 'boolean',
        ];
    }

    /**
     * Get the products created by the user.
     *
     * @return HasMany<Product, self>
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /**
     * Get the vendor store profile associated with the user.
     *
     * @return HasOne<Vendor, self>
     */
    public function vendor(): HasOne
    {
        return $this->hasOne(Vendor::class);
    }

    /**
     * Get the orders placed by the user.
     *
     * @return HasMany<Order, self>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * Get the shopping cart belonging to the user.
     *
     * @return HasOne<Cart, self>
     */
    public function cart(): HasOne
    {
        return $this->hasOne(Cart::class);
    }

    /**
     * Get the logistics errands created by the user.
     *
     * @return HasMany<LogisticsErrand, self>
     */
    public function logisticsErrands(): HasMany
    {
        return $this->hasMany(LogisticsErrand::class);
    }

    /**
     * Determine whether the user has the vendor role.
     */
    public function isVendor(): bool
    {
        return $this->role === UserRole::Vendor;
    }

    /**
     * Determine whether the user is an approved vendor.
     */
    public function isApprovedVendor(): bool
    {
        return $this->isVendor() && $this->vendor !== null && $this->vendor->isApproved();
    }

    /**
     * Determine whether the user has the admin role.
     */
    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }
}
