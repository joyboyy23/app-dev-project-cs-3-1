<?php

namespace Database\Factories;

use App\Models\OverallBudget;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OverallBudget>
 */
class OverallBudgetFactory extends Factory
{
    protected $model = OverallBudget::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'month' => now('Asia/Manila')->startOfMonth()->toDateString(),
            'limit_cents' => 50000,
        ];
    }
}
