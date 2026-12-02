<?php

namespace Database\Factories;

use App\Models\Budget;
use App\Models\Category;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Budget>
 */
class BudgetFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'category_id' => fn (array $attributes) => Category::factory()->expense()->create([
                'user_id' => $attributes['user_id'],
            ])->id,
            'month' => now()->startOfMonth()->toDateString(),
            'limit_cents' => fake()->numberBetween(1_000, 500_000),
            'rollover' => false,
        ];
    }
}
