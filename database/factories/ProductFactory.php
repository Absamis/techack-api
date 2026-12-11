<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->words(3, true);

        return [
            'user_id' => User::factory(),
            'vendor_id' => null,
            'name' => ucfirst($name),
            'slug' => Str::slug($name).'-'.fake()->unique()->randomNumber(4),
            'description' => fake()->paragraph(),
            'price' => fake()->randomFloat(2, 5, 500),
            'stock' => fake()->numberBetween(0, 100),
            'category' => fake()->randomElement(['Electronics', 'Books', 'Clothing', 'Home', 'Toys']),
            'image_url' => fake()->imageUrl(),
            'is_active' => true,
        ];
    }

    /**
     * Bind the product to a specific vendor and its user.
     */
    public function forVendor(Vendor $vendor): static
    {
        return $this->state(fn (array $attributes): array => [
            'user_id' => $vendor->user_id,
            'vendor_id' => $vendor->id,
        ]);
    }
}
