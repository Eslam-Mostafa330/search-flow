<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<\App\Models\Product>
 */
class ProductFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => ucwords($this->faker->words(rand(2, 4), true)),
            'description' => $this->faker->sentence(12),
            'category' => $this->faker->randomElement([
                'Electronics', 'Home', 'Toys', 'Fashion', 'Sports', 'Books', 'Grocery',
            ]),
            'price' => $this->faker->randomFloat(2, 5, 2000),
            'image' => null,
            'search_hits' => (int) round($this->faker->randomFloat(0, 0, 100000) ** 0.6),
            'sponsored' => $this->faker->boolean(8),
        ];
    }

    public function sponsored(): static
    {
        return $this->state(fn () => ['sponsored' => true]);
    }
}
