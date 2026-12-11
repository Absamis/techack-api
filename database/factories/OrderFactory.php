<?php

namespace Database\Factories;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $subtotal = fake()->randomFloat(2, 20, 500);
        $shippingFee = 10.00;

        return [
            'order_number' => 'ORD-'.now()->format('Ymd').'-'.strtoupper(Str::random(6)),
            'user_id' => User::factory(),
            'customer_name' => fake()->name(),
            'customer_email' => fake()->safeEmail(),
            'customer_phone' => fake()->phoneNumber(),
            'shipping_address' => fake()->streetAddress(),
            'shipping_city' => fake()->city(),
            'shipping_state' => fake()->state(),
            'shipping_country' => fake()->country(),
            'subtotal' => $subtotal,
            'shipping_fee' => $shippingFee,
            'discount_amount' => 0,
            'total' => round($subtotal + $shippingFee, 2),
            'status' => OrderStatus::Pending,
            'payment_status' => PaymentStatus::Paid,
            'notes' => null,
            'placed_at' => now(),
        ];
    }

    /**
     * Indicate that the order is unpaid.
     */
    public function unpaid(): static
    {
        return $this->state(fn (array $attributes): array => [
            'payment_status' => PaymentStatus::Pending,
        ]);
    }
}
