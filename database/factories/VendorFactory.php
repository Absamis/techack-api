<?php

namespace Database\Factories;

use App\Enums\VendorStatus;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Vendor>
 */
class VendorFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $storeName = fake()->unique()->company();

        return [
            'user_id' => User::factory()->vendor(),
            'store_name' => $storeName,
            'slug' => Str::slug($storeName).'-'.fake()->unique()->randomNumber(4),
            'description' => fake()->paragraph(),
            'business_email' => fake()->unique()->companyEmail(),
            'business_phone' => fake()->phoneNumber(),
            'address' => fake()->streetAddress(),
            'city' => fake()->city(),
            'state' => fake()->state(),
            'country' => fake()->country(),
            'logo_url' => fake()->imageUrl(300, 300),
            'banner_url' => fake()->imageUrl(1200, 400),
            'status' => VendorStatus::Approved,
            'rejection_reason' => null,
            'approved_at' => now(),
            'payout_details' => null,
        ];
    }

    /**
     * Indicate that the vendor is pending approval.
     */
    public function pending(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => VendorStatus::Pending,
            'approved_at' => null,
            'rejection_reason' => null,
        ]);
    }

    /**
     * Indicate that the vendor is suspended.
     */
    public function suspended(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => VendorStatus::Suspended,
        ]);
    }

    /**
     * Indicate that the vendor was rejected.
     */
    public function rejected(string $reason = 'Incomplete business verification documents.'): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => VendorStatus::Rejected,
            'approved_at' => null,
            'rejection_reason' => $reason,
        ]);
    }
}
